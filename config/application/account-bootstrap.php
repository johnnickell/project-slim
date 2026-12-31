<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresBootstrapEvidenceRepository;
use App\Adapter\Persistence\Account\PostgresPermissionRepository;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\RandomActivationCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\ResendInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\RetryInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\QueryHandler\FindInvitationDeliveryStatusHandler;
use Fight\AccessControl\Application\AccessControl\Bootstrap\CommandHandler\BootstrapSuperAdminHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedRoleDefinition;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $superAdminId = RoleId::fromString('a9c55e77-2a48-4e43-be7e-f62cb08d4b0b');
    // The starter's existing permissions are explicit per-User grants, not grants inherited from these Roles.
    $policy = new ManagedPolicy([], [
        new ManagedRoleDefinition($superAdminId, RoleName::fromString(Role::SUPER_ADMIN_NAME), []),
        new ManagedRoleDefinition(
            RoleId::fromString('a9c55e77-2a48-4e43-be7e-f62cb08d4b0c'),
            RoleName::fromString('ROLE_USER'),
            []
        )
    ]);

    $container->set('account.bootstrap.system_id', SystemId::generate(...));
    $container->set(BootstrapSuperAdminHandler::class, static fn (Container $container): BootstrapSuperAdminHandler =>
        new BootstrapSuperAdminHandler(
            $policy,
            new PostgresBootstrapEvidenceRepository($container->get(Connection::class), $superAdminId),
            $container->get(PostgresUsers::class),
            $container->get(PostgresRoleRepository::class),
            $container->get(PostgresPermissionRepository::class),
            $container->get(PostgresActivationGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            new RandomActivationCredential(),
            $container->get(SodiumInvitationCipher::class),
            $container->get(Clock::class)
        ));
    $container->set(
        RetryInvitationDeliveryHandler::class,
        static fn (Container $container): RetryInvitationDeliveryHandler => new RetryInvitationDeliveryHandler(
            $container->get(PostgresActivationGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        )
    );
    $container->set(
        ResendInvitationDeliveryHandler::class,
        static fn (Container $container): ResendInvitationDeliveryHandler => new ResendInvitationDeliveryHandler(
            $container->get(PostgresActivationGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            new RandomActivationCredential(),
            $container->get(SodiumInvitationCipher::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        )
    );
    $container->set(
        FindInvitationDeliveryStatusHandler::class,
        static fn (Container $container): FindInvitationDeliveryStatusHandler =>
            new FindInvitationDeliveryStatusHandler($container->get(PostgresActivationGrants::class))
    );

    /** @var ServiceAwareCommandRouter $commandRouter */
    $commandRouter = $container->get('messaging.command.router');
    $handlers = [
        BootstrapSuperAdminHandler::class, RetryInvitationDeliveryHandler::class, ResendInvitationDeliveryHandler::class
    ];
    foreach ($handlers as $handler) {
        $commandRouter->registerHandler($handler::commandRegistration(), $handler);
    }

    /** @var ServiceAwareQueryRouter $queryRouter */
    $queryRouter = $container->get('messaging.query.router');
    $queryRouter->registerHandler(
        FindInvitationDeliveryStatusHandler::queryRegistration(),
        FindInvitationDeliveryStatusHandler::class
    );
};
