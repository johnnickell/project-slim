<?php

declare(strict_types=1);

use App\Adapter\Console\BootstrapAdminCommand;
use App\Adapter\Console\BootstrapRecoveryCommand;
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
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\Bootstrap\CommandHandler\BootstrapSuperAdminHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedRoleDefinition;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Symfony\Component\Console\Application;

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

    $container->set(ManagedPolicy::class, static fn (): ManagedPolicy => $policy);
    $container->set('account.bootstrap.system_id', SystemId::generate(...));
    $container->set(
        BootstrapEvidenceRepository::class,
        static fn (Container $container): BootstrapEvidenceRepository =>
            new PostgresBootstrapEvidenceRepository($container->get(Connection::class))
    );
    $container->set(
        ActivationCredentialGenerator::class,
        static fn (): ActivationCredentialGenerator => new RandomActivationCredential()
    );
    $container->set(BootstrapSuperAdminHandler::class, static fn (Container $container): BootstrapSuperAdminHandler =>
        new BootstrapSuperAdminHandler(
            $container->get(ManagedPolicy::class),
            $container->get(BootstrapEvidenceRepository::class),
            $container->get(PostgresUsers::class),
            $container->get(PostgresRoleRepository::class),
            $container->get(PostgresPermissionRepository::class),
            $container->get(PostgresActivationGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            $container->get(ActivationCredentialGenerator::class),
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
            $container->get(ActivationCredentialGenerator::class),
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

    $container->set(BootstrapAdminCommand::class, static fn (Container $container): BootstrapAdminCommand =>
        new BootstrapAdminCommand(
            $container->get(SynchronousCommandBus::class),
            $container->get('account.bootstrap.system_id')
        ));
    $recoveryOperations = ['invitation', 'deliver'];
    foreach ($recoveryOperations as $operation) {
        $container->set(
            'account.bootstrap.console.'.$operation,
            static fn (Container $container): BootstrapRecoveryCommand => new BootstrapRecoveryCommand(
                $operation,
                $container->get(SynchronousCommandBus::class),
                $container->get(QueryBus::class),
                static fn (): PostgresActivationGrants => $container->get(PostgresActivationGrants::class),
                $container->get('account.bootstrap.system_id')
            )
        );
    }
    $container->set(Application::class, static function (Container $container) use ($recoveryOperations): Application {
        $console = new Application('Slim account console');
        $console->setAutoExit(false);
        $console->setCatchExceptions(false);
        $console->setCatchErrors(false);
        $console->addCommand($container->get(BootstrapAdminCommand::class));
        foreach ($recoveryOperations as $operation) {
            $console->addCommand($container->get('account.bootstrap.console.'.$operation));
        }

        return $console;
    });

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
