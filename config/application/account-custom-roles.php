<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Catalog\CatalogResponder;
use App\Adapter\Http\Catalog\CreateCustomRoleAction;
use App\Adapter\Http\Catalog\GrantRolePermissionAction;
use App\Adapter\Http\Catalog\RemoveCustomRoleAction;
use App\Adapter\Http\Catalog\RenameCustomRoleAction;
use App\Adapter\Http\Catalog\RevokeRolePermissionAction;
use App\Adapter\Http\Catalog\RoleWriteSecurity;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\PostgresAuditEvidenceRepository;
use App\Adapter\Persistence\Account\PostgresPermissionRepository;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresRoleWriteTransaction;
use App\Adapter\Persistence\Account\PostgresUsers;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\CreateCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\GrantPermissionToCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\RemoveCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\RenameCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\RevokePermissionFromCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(
        PostgresRoleWriteTransaction::class,
        static fn (Container $container): PostgresRoleWriteTransaction =>
            new PostgresRoleWriteTransaction($container->get(Connection::class))
    );
    $container->set(RoleWriteSecurity::class, static fn (Container $container): RoleWriteSecurity =>
        new RoleWriteSecurity(
            $container->get(CurrentAccountPrincipal::class)->resolve(...),
            $container->get(PostgresRoleWriteTransaction::class),
            $container->get(Connection::class)
        ));
    $container->set(PostgresRoleRepository::class, static fn (Container $container): PostgresRoleRepository =>
        new PostgresRoleRepository($container->get(Connection::class)));
    $container->set(
        PostgresPermissionRepository::class,
        static fn (Container $container): PostgresPermissionRepository =>
            new PostgresPermissionRepository($container->get(Connection::class))
    );
    $container->set(AuditEvidenceRepository::class, static fn (Container $container): AuditEvidenceRepository =>
        new PostgresAuditEvidenceRepository($container->get(Connection::class)));

    foreach ([CreateCustomRoleHandler::class, RenameCustomRoleHandler::class] as $handler) {
        $container->set($handler, static fn (Container $container): object => new $handler(
            $container->get(PostgresRoleRepository::class),
            $container->get(Clock::class),
            $container->get(PostgresRoleWriteTransaction::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        ));
    }
    $container->set(RemoveCustomRoleHandler::class, static fn (Container $container): RemoveCustomRoleHandler =>
        new RemoveCustomRoleHandler(
            $container->get(PostgresRoleRepository::class),
            $container->get(PostgresUsers::class),
            $container->get(Clock::class),
            $container->get(PostgresRoleWriteTransaction::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        ));

    $membershipHandlers = [GrantPermissionToCustomRoleHandler::class, RevokePermissionFromCustomRoleHandler::class];
    foreach ($membershipHandlers as $handler) {
        $container->set($handler, static fn (Container $container): object => new $handler(
            $container->get(PostgresRoleRepository::class),
            $container->get(PostgresPermissionRepository::class),
            $container->get(Clock::class),
            $container->get(PostgresRoleWriteTransaction::class),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        ));
    }

    /** @var ServiceAwareCommandRouter $router */
    $router = $container->get('messaging.command.router');
    $handlers = [CreateCustomRoleHandler::class, RenameCustomRoleHandler::class, RemoveCustomRoleHandler::class,
        ...$membershipHandlers];
    foreach ($handlers as $handler) {
        $router->registerHandler($handler::commandRegistration(), $handler);
    }

    foreach ([CreateCustomRoleAction::class, RemoveCustomRoleAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CommandBus::class),
            $container->get(AccountResponder::class),
            $container->get(PostgresRoleWriteTransaction::class)->fence(...)
        ));
    }
    foreach ([GrantRolePermissionAction::class, RevokeRolePermissionAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CommandBus::class),
            $container->get(PostgresRoleRepository::class),
            $container->get(AccountResponder::class),
            $container->get(PostgresRoleWriteTransaction::class)->fence(...)
        ));
    }
    $container->set(RenameCustomRoleAction::class, static fn (Container $container): RenameCustomRoleAction =>
        new RenameCustomRoleAction(
            $container->get(CommandBus::class),
            $container->get(PostgresRoleRepository::class),
            $container->get(CatalogResponder::class),
            $container->get(PostgresRoleWriteTransaction::class)->fence(...)
        ));
};
