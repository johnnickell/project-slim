<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountForm;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\ActivateAction;
use App\Adapter\Http\Account\ChangePasswordAction;
use App\Adapter\Http\Account\CompletePasswordResetAction;
use App\Adapter\Http\Account\CsrfAction;
use App\Adapter\Http\Account\CurrentPrincipalAction;
use App\Adapter\Http\Account\ListOwnedSessionsAction;
use App\Adapter\Http\Account\LoginAction;
use App\Adapter\Http\Account\LogoutAction;
use App\Adapter\Http\Account\OwnSessionActionSecurity;
use App\Adapter\Http\Account\RefreshAction;
use App\Adapter\Http\Account\RequestPasswordResetAction;
use App\Adapter\Http\Account\RevokeOwnedSessionAction;
use App\Adapter\Http\Account\ValidationAction;
use Slim\App;

/** @var App $app */
$app->get('/api/v1/auth/csrf', CsrfAction::class.':handle')->setName('api.v1.auth.csrf');
$app->get('/api/v1/me', CurrentPrincipalAction::class.':handle')->setName('api.v1.me');
$app->get('/api/v1/me/sessions', ListOwnedSessionsAction::class.':handle')
    ->setName('api.v1.me.sessions')->add(OwnSessionActionSecurity::class);
$app->delete('/api/v1/me/sessions/{sessionId}', RevokeOwnedSessionAction::class.':handle')
    ->setName('api.v1.me.sessions.revoke')
    ->add(new AccountInput(AccountForm::SESSION))->add(OwnSessionActionSecurity::class);
$app->get('/api/v1/validations/{form}', ValidationAction::class.':handle')->setName('api.v1.validations.show');
foreach ([
    'activate' => [ActivateAction::class, AccountForm::ACTIVATION],
    'login'    => [LoginAction::class, AccountForm::LOGIN],
    'refresh'  => [RefreshAction::class, AccountForm::SESSION],
    'logout'   => [LogoutAction::class, AccountForm::SESSION],
    'password-reset' => [RequestPasswordResetAction::class, AccountForm::RESET_REQUEST],
    'password-reset/complete' => [CompletePasswordResetAction::class, AccountForm::RESET_COMPLETION],
    'password/change' => [ChangePasswordAction::class, AccountForm::PASSWORD_CHANGE]
] as $operation => [$action, $form]) {
    $app->post('/api/v1/auth/'.$operation, $action.':handle')
        ->setName('api.v1.auth.'.str_replace('/', '.', $operation))
        ->add('account.guard.'.$operation)
        ->add(new AccountInput($form));
}
