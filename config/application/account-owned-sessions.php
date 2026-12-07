<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Account\ListOwnedSessionsAction;
use App\Adapter\Http\Account\OwnedSessionsResponder;
use App\Adapter\Http\Account\RevokeOwnedSessionAction;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\SessionRevocationAdmission;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use Fight\AccessControl\Application\AccessControl\RefreshSession\CommandHandler\RevokeSessionHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\QueryHandler\ListActiveSessionsHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionAdministrationAuthorization;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Exception\SessionAdministrationAuthorizationException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $selfOnly = new class implements SessionAdministrationAuthorization {
        /**
         * @inheritDoc
         */
        public function assertCanManageSessions(UserId $actorId, UserId $userId): void
        {
            throw new SessionAdministrationAuthorizationException('The Slim self-service routes never act for another user.');
        }
    };
    $container->set(SessionRevocationAdmission::class, static fn (): SessionRevocationAdmission => new SessionRevocationAdmission());
    $container->set(ListActiveSessionsHandler::class, static fn (Container $c): ListActiveSessionsHandler => new ListActiveSessionsHandler(
        $c->get(SqliteRefreshSessions::class), $c->get(Clock::class), $selfOnly
    ));
    $container->set(RevokeSessionHandler::class, static fn (Container $c): RevokeSessionHandler => new RevokeSessionHandler(
        $c->get(SqliteRefreshSessions::class),
        $c->get(Clock::class),
        $selfOnly,
        new SqliteAccountUnitOfWork($c->get('account.connection'), $c->get(SessionRevocationAdmission::class)->admit(...)),
        $c->get(EventDispatcher::class)
    ));
    $container->set(ListOwnedSessionsAction::class, static function (Container $c): ListOwnedSessionsAction {
        /** @var ServiceAwareQueryRouter $router */
        $router = $c->get('messaging.query.router');
        $router->registerHandler(ListActiveSessionsHandler::queryRegistration(), ListActiveSessionsHandler::class);

        return new ListOwnedSessionsAction(
            $c->get(CurrentAccountPrincipal::class),
            $c->get(QueryBus::class),
            new OwnedSessionsResponder($c->get(AccountResponder::class))
        );
    });
    $container->set(RevokeOwnedSessionAction::class, static function (Container $c): RevokeOwnedSessionAction {
        /** @var ServiceAwareCommandRouter $router */
        $router = $c->get('messaging.command.router');
        $router->registerHandler(RevokeSessionHandler::commandRegistration(), RevokeSessionHandler::class);

        return new RevokeOwnedSessionAction(
            $c->get(CurrentAccountPrincipal::class),
            $c->get(SessionRevocationAdmission::class),
            $c->get(CommandBus::class),
            $c->get(AccountResponder::class)
        );
    });
};
