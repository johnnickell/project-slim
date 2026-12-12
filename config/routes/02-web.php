<?php

declare(strict_types=1);

use App\Adapter\Http\IndexAction;
use Slim\App;

/** @var App $app */
$app->get('/', IndexAction::class.':handle')->setName('app.index');
$app->get('/activate', IndexAction::class.':handle')->setName('app.activate');
$app->get('/sign-in', IndexAction::class.':handle')->setName('app.sign-in');
$app->get('/reset-password', IndexAction::class.':handle')->setName('app.reset-password');
$app->get('/reset-password/complete', IndexAction::class.':handle')->setName('app.reset-password.complete');
$app->get('/change-password', IndexAction::class.':handle')->setName('app.change-password');
$app->get('/sessions', IndexAction::class.':handle')->setName('app.sessions');
$app->get('/permissions', IndexAction::class.':handle')->setName('app.permissions');
$app->get('/roles', IndexAction::class.':handle')->setName('app.roles');
