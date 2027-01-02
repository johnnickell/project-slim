<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\Invitation\IssueInvitationAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Invitation\InvitationResponder;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresInvitationAdmission;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\EventSubscriber\InvitationDeliverySubscriber;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\InvitePendingUserHandler;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\User\Event\UserInvited;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Adapter\Messaging\Command\Sync\CommandPipeline;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Event\Sync\ServiceAwareEventDispatcher;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Utility\ClassName;

return static function (Container $container): void {
    $admission = new PostgresInvitationAdmission();
    /** @var CommandPipeline $pipeline */
    $pipeline = $container->get('messaging.command.bus');
    $pipeline->addFilter($admission);
    $container->set(InvitePendingUserHandler::class, static function (Container $container) use (
        $admission
    ): InvitePendingUserHandler {
        $connection = $container->get(Connection::class);

        return new InvitePendingUserHandler(
            $container->get(PostgresUsers::class),
            $container->get(PostgresActivationGrants::class),
            new PostgresAccountUnitOfWork(
                $connection,
                static fn () => $admission->admit($connection),
                new DbalTransactionalUnitOfWork($connection)
            ),
            $container->get(ActivationCredentialGenerator::class),
            $container->get(SodiumInvitationCipher::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class),
            $container->get(ManagedPolicy::class),
            $container->get(PostgresRoleRepository::class)
        );
    });
    /** @var ServiceAwareCommandRouter $router */
    $router = $container->get('messaging.command.router');
    $router->registerHandler(InvitePendingUserHandler::commandRegistration(), InvitePendingUserHandler::class);

    /** @var ServiceAwareEventDispatcher $events */
    $events = $container->get('messaging.event.dispatcher');
    $events->addHandler(
        ClassName::underscore(UserInvited::class),
        static function (EventMessage $event) use ($container): void {
            try {
                new InvitationDeliverySubscriber($container->get(CommandBus::class))->onUserInvited($event);
            } catch (Throwable) {
                // Intake committed before this event. Only the delivery handler may record a delivery outcome.
            }
        }
    );

    $container->set(InvitationResponder::class, static fn (Container $container): InvitationResponder =>
        new InvitationResponder(
            $container->get(AccountResponder::class),
            $container->get(JSendResponseFactory::class)
        ));
    $container->set(IssueInvitationAction::class, static fn (Container $container): IssueInvitationAction =>
        new IssueInvitationAction($container->get(CommandBus::class), $container->get(InvitationResponder::class)));
};
