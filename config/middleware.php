<?php

declare(strict_types=1);

use App\Adapter\Http\JsonRequestBodyMiddleware;
use App\Adapter\Http\SlimHttpExceptionMiddleware;
use Fight\Common\Adapter\Http\Error\SafeHttpDiagnostics;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Adapter\Middleware\Psr15\JsonRequestMiddleware;
use Fight\Common\Adapter\Middleware\Psr15\SafeJSendErrorMiddleware;
use Psr\Container\ContainerInterface;
use Slim\App;

/** @var App $app */
/** @var ContainerInterface $container */
// Slim executes middleware last-in, first-out: safe error -> JSON -> Slim translation -> routing -> route.
$app->addRoutingMiddleware();
$app->add(new SlimHttpExceptionMiddleware());
$app->add(new JsonRequestBodyMiddleware(new JsonRequestMiddleware()));
$app->add(new SafeJSendErrorMiddleware(
    $container->get(JSendResponseFactory::class),
    new SafeHttpErrorPolicy(),
    new class implements SafeHttpDiagnostics {
        public function report(Throwable $failure): void
        {
            // This starter does not publish request failure diagnostics.
        }
    }
));
