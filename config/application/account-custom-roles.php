<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Catalog\CatalogResponder;
use App\Adapter\Http\Catalog\CreateCustomRoleAction;
use App\Adapter\Http\Catalog\GrantRolePermissionAction;
use App\Adapter\Http\Catalog\RemoveCustomRoleAction;
use App\Adapter\Http\Catalog\RenameCustomRoleAction;
use App\Adapter\Http\Catalog\RevokeRolePermissionAction;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresCustomRoles;
use App\Adapter\Persistence\Account\PostgresRoleAudit;
use App\Adapter\Persistence\Account\PostgresRolePermissions;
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
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;

return static function (Container $services): void {
    $services->set(CurrentRoleWriteAuthority::class, static fn (Container $c): CurrentRoleWriteAuthority =>
        new CurrentRoleWriteAuthority(
            $c->get(CurrentAccountPrincipal::class)->resolve(...),
            $c->get(Connection::class),
            $c->get(CommandBus::class),
            $c->get(PostgresCustomRoles::class)
        ));
    $services->set(PostgresCustomRoles::class, static fn (Container $c): PostgresCustomRoles =>
        new PostgresCustomRoles($c->get(Connection::class)));
    $services->set(PostgresRolePermissions::class, static fn (Container $c): PostgresRolePermissions =>
        new PostgresRolePermissions($c->get(Connection::class)));
    $services->set(AuditEvidenceRepository::class, static fn (Container $c): AuditEvidenceRepository =>
        new PostgresRoleAudit($c->get(Connection::class)));
    $services->set('account.roles.unit_of_work', static fn (Container $c): PostgresAccountUnitOfWork =>
        new PostgresAccountUnitOfWork(
            $c->get(Connection::class),
            $c->get(CurrentRoleWriteAuthority::class)->admit(...)
        ));

    foreach ([CreateCustomRoleHandler::class, RenameCustomRoleHandler::class] as $handler) {
        $services->set($handler, static fn (Container $c): object => new $handler(
            $c->get(PostgresCustomRoles::class),
            $c->get(Clock::class),
            $c->get('account.roles.unit_of_work'),
            $c->get(EventDispatcher::class),
            $c->get(AuditEvidenceRepository::class)
        ));
    }
    $services->set(RemoveCustomRoleHandler::class, static fn (Container $c): RemoveCustomRoleHandler =>
        new RemoveCustomRoleHandler(
            $c->get(PostgresCustomRoles::class),
            $c->get(PostgresUsers::class),
            $c->get(Clock::class),
            $c->get('account.roles.unit_of_work'),
            $c->get(EventDispatcher::class),
            $c->get(AuditEvidenceRepository::class)
        ));

    $membershipHandlers = [GrantPermissionToCustomRoleHandler::class, RevokePermissionFromCustomRoleHandler::class];
    foreach ($membershipHandlers as $handler) {
        $services->set($handler, static fn (Container $c): object => new $handler(
            $c->get(PostgresCustomRoles::class),
            $c->get(PostgresRolePermissions::class),
            $c->get(Clock::class),
            $c->get('account.roles.unit_of_work'),
            $c->get(EventDispatcher::class),
            $c->get(AuditEvidenceRepository::class)
        ));
    }

    /** @var ServiceAwareCommandRouter $router */
    $router = $services->get('messaging.command.router');
    $handlers = [CreateCustomRoleHandler::class, RenameCustomRoleHandler::class, RemoveCustomRoleHandler::class,
        ...$membershipHandlers];
    foreach ($handlers as $handler) {
        $router->registerHandler($handler::commandRegistration(), $handler);
    }

    $actions = [CreateCustomRoleAction::class, RemoveCustomRoleAction::class,
        GrantRolePermissionAction::class, RevokeRolePermissionAction::class];
    foreach ($actions as $action) {
        $services->set($action, static fn (Container $c): object => new $action(
            $c->get(CurrentRoleWriteAuthority::class),
            $c->get(AccountResponder::class)
        ));
    }
    $services->set(RenameCustomRoleAction::class, static fn (Container $c): RenameCustomRoleAction =>
        new RenameCustomRoleAction(
            $c->get(CurrentRoleWriteAuthority::class),
            $c->get(QueryBus::class),
            $c->get(CatalogResponder::class)
        ));
};
