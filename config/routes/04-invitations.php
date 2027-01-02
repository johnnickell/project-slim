<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Invitation\IssueInvitationAction;
use Slim\App;

/** @var App $app */
$app->post('/api/v1/invitations', IssueInvitationAction::class.':handle')
    ->setName('api.v1.invitations.issue')
    ->add(new AccountInput())->add(AccountActionSecurity::class);
