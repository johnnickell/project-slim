<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountForm;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Catalog\CreateCustomRoleAction;
use App\Adapter\Http\Catalog\GetPermissionAction;
use App\Adapter\Http\Catalog\GetRoleAction;
use App\Adapter\Http\Catalog\GetRoleMembershipAction;
use App\Adapter\Http\Catalog\GrantRolePermissionAction;
use App\Adapter\Http\Catalog\ListPermissionsAction;
use App\Adapter\Http\Catalog\ListRolesAction;
use App\Adapter\Http\Catalog\RemoveCustomRoleAction;
use App\Adapter\Http\Catalog\RenameCustomRoleAction;
use App\Adapter\Http\Catalog\RevokeRolePermissionAction;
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

$app->post('/api/v1/roles', CreateCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.create')
    ->add(new AccountInput(AccountForm::CREATE_ROLE))->add(AccountActionSecurity::class);
$app->patch('/api/v1/roles/{roleId}', RenameCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.rename')
    ->add(new AccountInput(AccountForm::RENAME_ROLE))->add(AccountActionSecurity::class);
$app->delete('/api/v1/roles/{roleId}', RemoveCustomRoleAction::class.':handle')
    ->setName('api.v1.roles.remove')
    ->add(new AccountInput(AccountForm::CONFIRMED_ROLE_REVISION))->add(AccountActionSecurity::class);
$app->put('/api/v1/roles/{roleId}/permissions/{permissionId}', GrantRolePermissionAction::class.':handle')
    ->setName('api.v1.roles.permissions.grant')
    ->add(new AccountInput(AccountForm::CONFIRMED_ROLE_REVISION))->add(AccountActionSecurity::class);
$app->delete('/api/v1/roles/{roleId}/permissions/{permissionId}', RevokeRolePermissionAction::class.':handle')
    ->setName('api.v1.roles.permissions.revoke')
    ->add(new AccountInput(AccountForm::CONFIRMED_ROLE_REVISION))->add(AccountActionSecurity::class);
