<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\Permission\GetPermissionAction;
use App\Adapter\Http\Api\V1\Permission\ListPermissionsAction;
use App\Adapter\Http\Api\V1\Role\GetRoleAction;
use App\Adapter\Http\Api\V1\Role\GetRoleMembershipAction;
use App\Adapter\Http\Api\V1\Role\ListRolesAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Adapter\Persistence\Account\PostgresCatalogReads;
use App\Application\Account\CatalogReads;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(PostgresCatalogReads::class, static fn (Container $container): PostgresCatalogReads =>
        new PostgresCatalogReads($container->get(Connection::class)));
    $container->set(CatalogReads::class, static fn (Container $container): CatalogReads =>
        new CatalogReads($container->get(QueryBus::class)));
    $container->set(CatalogResponder::class, static fn (Container $container): CatalogResponder =>
        new CatalogResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    foreach (
        [ListRoles::class, ListPermissions::class, GetRoleById::class, GetPermissionById::class,
        PostgresCatalogReads::queryRegistration()] as $query
    ) {
        $router->registerHandler($query, PostgresCatalogReads::class);
    }

    foreach (
        [ListRolesAction::class, GetRoleAction::class, GetRoleMembershipAction::class,
        ListPermissionsAction::class, GetPermissionAction::class] as $action
    ) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CatalogReads::class),
            $container->get(CatalogResponder::class)
        ));
    }
};
