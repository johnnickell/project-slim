<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Catalog\GetPermissionAction;
use App\Adapter\Http\Catalog\GetRoleAction;
use App\Adapter\Http\Catalog\GetRoleMembershipAction;
use App\Adapter\Http\Catalog\ListPermissionsAction;
use App\Adapter\Http\Catalog\ListRolesAction;
use Slim\App;

/** @var App $app */
$app->get('/api/v1/roles', ListRolesAction::class.':handle')
    ->setName('api.v1.roles.list')->add(AccountActionSecurity::class);
$app->get('/api/v1/roles/{roleId}', GetRoleAction::class.':handle')
    ->setName('api.v1.roles.show')->add(AccountActionSecurity::class);
$app->get('/api/v1/roles/{roleId}/permissions', GetRoleMembershipAction::class.':handle')
    ->setName('api.v1.roles.membership')->add(AccountActionSecurity::class);
$app->get('/api/v1/permissions', ListPermissionsAction::class.':handle')
    ->setName('api.v1.permissions.list')->add(AccountActionSecurity::class);
$app->get('/api/v1/permissions/{permissionId}', GetPermissionAction::class.':handle')
    ->setName('api.v1.permissions.show')->add(AccountActionSecurity::class);
