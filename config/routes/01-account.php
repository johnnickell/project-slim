<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Auth\ActivateAction;
use App\Adapter\Http\Api\V1\Auth\ChangePasswordAction;
use App\Adapter\Http\Api\V1\Auth\CompletePasswordResetAction;
use App\Adapter\Http\Api\V1\Auth\CsrfAction;
use App\Adapter\Http\Api\V1\Auth\LoginAction;
use App\Adapter\Http\Api\V1\Auth\LogoutAction;
use App\Adapter\Http\Api\V1\Auth\RefreshAction;
use App\Adapter\Http\Api\V1\Auth\RequestPasswordResetAction;
use App\Adapter\Http\Api\V1\Me\CurrentPrincipalAction;
use App\Adapter\Http\Api\V1\Me\ListOwnedSessionsAction;
use App\Adapter\Http\Api\V1\Me\RevokeOwnedSessionAction;
use App\Adapter\Http\Api\V1\Validation\ValidationAction;
use Slim\App;

/** @var App $app */
$app->get('/api/v1/auth/csrf', CsrfAction::class.':handle')->setName('api.v1.auth.csrf');
$app->get('/api/v1/me', CurrentPrincipalAction::class.':handle')->setName('api.v1.me');
$app->get('/api/v1/me/sessions', ListOwnedSessionsAction::class.':handle')
    ->setName('api.v1.me.sessions')->add(AccountActionSecurity::class);
$app->delete('/api/v1/me/sessions/{sessionId}', RevokeOwnedSessionAction::class.':handle')
    ->setName('api.v1.me.sessions.revoke')
    ->add(new AccountInput())->add(AccountActionSecurity::class);
$app->get('/api/v1/validations/{form}', ValidationAction::class.':handle')->setName('api.v1.validations.show');
$authActions = [
    'activate'                => ActivateAction::class,
    'login'                   => LoginAction::class,
    'refresh'                 => RefreshAction::class,
    'logout'                  => LogoutAction::class,
    'password-reset'          => RequestPasswordResetAction::class,
    'password-reset/complete' => CompletePasswordResetAction::class,
    'password/change'         => ChangePasswordAction::class
];
foreach ($authActions as $operation => $action) {
    $app->post('/api/v1/auth/'.$operation, $action.':handle')
        ->setName('api.v1.auth.'.str_replace('/', '.', $operation))
        ->add('account.guard.'.$operation)
        ->add(new AccountInput());
}
