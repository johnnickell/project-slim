<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Account\ListOwnedSessionsAction;
use App\Adapter\Http\Account\OwnSessionActionSecurity;
use App\Adapter\Http\Account\OwnedSessionsResponder;
use App\Adapter\Http\Account\RevokeOwnedSessionAction;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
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

return static function (Container $services): void {
    $selfOnly = new class implements SessionAdministrationAuthorization {
        /**
         * @inheritDoc
         */
        public function assertCanManageSessions(UserId $actorId, UserId $userId): void
        {
            throw new SessionAdministrationAuthorizationException('The Slim self-service routes never act for another user.');
        }
    };
    $services->set(OwnSessionActionSecurity::class, static fn (Container $container): OwnSessionActionSecurity =>
        new OwnSessionActionSecurity($container->get(CurrentAccountPrincipal::class)));
    $services->set(ListActiveSessionsHandler::class, static fn (Container $container): ListActiveSessionsHandler =>
        new ListActiveSessionsHandler($container->get(PostgresRefreshSessions::class), $container->get(Clock::class), $selfOnly));
    $services->set(RevokeSessionHandler::class, static fn (Container $container): RevokeSessionHandler => new RevokeSessionHandler(
        $container->get(PostgresRefreshSessions::class),
        $container->get(Clock::class),
        $selfOnly,
        $container->get(PostgresAccountUnitOfWork::class),
        $container->get(EventDispatcher::class)
    ));
    $services->set(ListOwnedSessionsAction::class, static function (Container $container): ListOwnedSessionsAction {
        /** @var ServiceAwareQueryRouter $router */
        $router = $container->get('messaging.query.router');
        $router->registerHandler(ListActiveSessionsHandler::queryRegistration(), ListActiveSessionsHandler::class);

        return new ListOwnedSessionsAction(
            $container->get(QueryBus::class),
            new OwnedSessionsResponder($container->get(AccountResponder::class))
        );
    });
    $services->set(RevokeOwnedSessionAction::class, static function (Container $container): RevokeOwnedSessionAction {
        /** @var ServiceAwareCommandRouter $router */
        $router = $container->get('messaging.command.router');
        $router->registerHandler(RevokeSessionHandler::commandRegistration(), RevokeSessionHandler::class);

        return new RevokeOwnedSessionAction($container->get(CommandBus::class), $container->get(AccountResponder::class));
    });
};
