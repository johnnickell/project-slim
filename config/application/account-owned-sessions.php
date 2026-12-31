<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\Me\ListOwnedSessionsAction;
use App\Adapter\Http\Api\V1\Me\RevokeOwnedSessionAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Me\OwnedSessionsResponder;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use Fight\AccessControl\Application\AccessControl\RefreshSession\CommandHandler\RevokeSessionHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\QueryHandler\ListActiveSessionsHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionAdministrationAuthorization;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Exception\SessionAdministrationAuthorizationException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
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
            throw new SessionAdministrationAuthorizationException(
                'The Slim self-service routes never act for another user.'
            );
        }
    };
    $container->set(ListActiveSessionsHandler::class, static fn (Container $container): ListActiveSessionsHandler =>
        new ListActiveSessionsHandler(
            $container->get(PostgresRefreshSessions::class),
            $container->get(Clock::class),
            $selfOnly
        ));
    $container->set(RevokeSessionHandler::class, static fn (Container $container): RevokeSessionHandler =>
        new RevokeSessionHandler(
            $container->get(PostgresRefreshSessions::class),
            $container->get(Clock::class),
            $selfOnly,
            $container->get(PostgresAccountUnitOfWork::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        ));
    $container->set(OwnedSessionsResponder::class, static fn (Container $container): OwnedSessionsResponder =>
        new OwnedSessionsResponder(
            $container->get(AccountResponder::class),
            $container->get(JSendResponseFactory::class)
        ));
    $container->set(ListOwnedSessionsAction::class, static function (Container $container): ListOwnedSessionsAction {
        /** @var ServiceAwareQueryRouter $router */
        $router = $container->get('messaging.query.router');
        $router->registerHandler(ListActiveSessionsHandler::queryRegistration(), ListActiveSessionsHandler::class);

        return new ListOwnedSessionsAction(
            $container->get(QueryBus::class),
            $container->get(OwnedSessionsResponder::class)
        );
    });
    $container->set(RevokeOwnedSessionAction::class, static function (Container $container): RevokeOwnedSessionAction {
        /** @var ServiceAwareCommandRouter $router */
        $router = $container->get('messaging.command.router');
        $router->registerHandler(RevokeSessionHandler::commandRegistration(), RevokeSessionHandler::class);

        return new RevokeOwnedSessionAction(
            $container->get(CommandBus::class),
            $container->get(OwnedSessionsResponder::class)
        );
    });
};
