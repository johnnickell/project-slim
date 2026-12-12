<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Web\HomeAction;
use Slim\App;

/** @var App $app */
$app->get('/', HomeAction::class.':handle')->setName('app.index');
