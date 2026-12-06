<?php

declare(strict_types=1);

use App\Adapter\Http\IndexAction;
use Slim\App;

/** @var App $app */
$app->get('/', IndexAction::class.':handle')->setName('app.index');
$app->get('/activate', IndexAction::class.':handle')->setName('app.activate');
$app->get('/sign-in', IndexAction::class.':handle')->setName('app.sign-in');
