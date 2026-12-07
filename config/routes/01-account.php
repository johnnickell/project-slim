<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountForm;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\ActivateAction;
use App\Adapter\Http\Account\CsrfAction;
use App\Adapter\Http\Account\CurrentPrincipalAction;
use App\Adapter\Http\Account\LoginAction;
use App\Adapter\Http\Account\LogoutAction;
use App\Adapter\Http\Account\RefreshAction;
use App\Adapter\Http\Account\ValidationAction;
use Slim\App;

/** @var App $app */
$app->get('/api/v1/auth/csrf', CsrfAction::class.':handle')->setName('api.v1.auth.csrf');
$app->get('/api/v1/me', CurrentPrincipalAction::class.':handle')->setName('api.v1.me');
$app->get('/api/v1/validations/{form}', ValidationAction::class.':handle')->setName('api.v1.validations.show');
foreach ([
    'activate' => [ActivateAction::class, AccountForm::ACTIVATION],
    'login'    => [LoginAction::class, AccountForm::LOGIN],
    'refresh'  => [RefreshAction::class, AccountForm::SESSION],
    'logout'   => [LogoutAction::class, AccountForm::SESSION]
] as $operation => [$action, $form]) {
    $app->post('/api/v1/auth/'.$operation, $action.':handle')
        ->setName('api.v1.auth.'.$operation)
        ->add('account.guard.'.$operation)
        ->add(new AccountInput($form));
}
