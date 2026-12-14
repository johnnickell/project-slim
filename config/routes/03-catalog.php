<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Permission\GetPermissionAction;
use App\Adapter\Http\Api\V1\Permission\ListPermissionsAction;
use App\Adapter\Http\Api\V1\Role\CreateCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\GetRoleAction;
use App\Adapter\Http\Api\V1\Role\GetRoleMembershipAction;
use App\Adapter\Http\Api\V1\Role\GrantRolePermissionAction;
use App\Adapter\Http\Api\V1\Role\ListRolesAction;
use App\Adapter\Http\Api\V1\Role\RemoveCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RenameCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RevokeRolePermissionAction;
use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Catalog\RoleWriteSecurity;
use Slim\App;

/** @var App $app */
$app->get('/api/v1/users', ListUsersAction::class.':handle')
    ->setName('api.v1.users.list')->add(AccountActionSecurity::class);
$app->get('/api/v1/users/{userId}', GetUserAction::class.':handle')
    ->setName('api.v1.users.show')->add(AccountActionSecurity::class);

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

$app->post('/api/v1/roles', CreateCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.create')
    ->add(new AccountInput())->add(RoleWriteSecurity::class);
$app->patch('/api/v1/roles/{roleId}', RenameCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.rename')
    ->add(new AccountInput())->add(RoleWriteSecurity::class);
$app->delete('/api/v1/roles/{roleId}', RemoveCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.remove')
    ->add(new AccountInput())->add(RoleWriteSecurity::class);
$app->put('/api/v1/roles/{roleId}/permissions/{permissionId}', GrantRolePermissionAction::class.':handle')
    ->setName('api.v1.roles.permissions.grant')
    ->add(new AccountInput())->add(RoleWriteSecurity::class);
$app->delete('/api/v1/roles/{roleId}/permissions/{permissionId}', RevokeRolePermissionAction::class.':handle')
    ->setName('api.v1.roles.permissions.revoke')
    ->add(new AccountInput())->add(RoleWriteSecurity::class);
