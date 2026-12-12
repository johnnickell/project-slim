<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountApiBoundary;
use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Account\SameOriginAccount;
use App\Adapter\Http\Action\Web\HomeAction;
use App\Adapter\Http\JsonRequestBodyMiddleware;
use App\Adapter\Http\SlimHttpExceptionMiddleware;
use Fight\Common\Adapter\Http\Error\SafeHttpDiagnostics;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Adapter\Middleware\Psr15\JsonRequestMiddleware;
use Fight\Common\Adapter\Middleware\Psr15\SafeJSendErrorMiddleware;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;
use Slim\Middleware\RoutingMiddleware;

/** @var App $app */
/** @var ContainerInterface $container */
// Slim runs last-in first: headers/transport -> safe failures -> translation -> origin -> routing.
// Own-session and catalog routes check each matched Action permission before input validation and dispatch.
// Other account mutations run their existing input validation, endpoint guard and Action.
$routing = new RoutingMiddleware($app->getRouteResolver(), $app->getRouteCollector()->getRouteParser());
$responseFactory = $app->getResponseFactory();
$app->add(function (
    ServerRequestInterface $request,
    RequestHandlerInterface $handler
) use (
    $routing,
    $container,
    $responseFactory
): ResponseInterface {
    try {
        $routedRequest = $routing->performRouting($request);
    } catch (HttpNotFoundException $failure) {
        // A real route or method failure always wins over the browser shell.
        if ($request->getMethod() !== 'GET') {
            throw $failure;
        }

        return $container->get(HomeAction::class)->handle($request, $responseFactory->createResponse());
    }

    return $handler->handle($routedRequest);
});
$app->add(new SameOriginAccount());
$app->add(new SlimHttpExceptionMiddleware());
$json = new JsonRequestBodyMiddleware(new JsonRequestMiddleware());
$app->add(fn (ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface =>
    AccountApiBoundary::includes($request) ? $handler->handle($request) : $json->process($request, $handler));
$policy = new SafeHttpErrorPolicy();
$responses = $container->get(JSendResponseFactory::class);
$app->add(new SafeJSendErrorMiddleware(
    $responses,
    $policy,
    new class implements SafeHttpDiagnostics {
        /**
         * @inheritDoc
         */
        public function report(Throwable $failure): void
        {
            // This starter does not publish request failure diagnostics.
        }
    }
));
$app->add(new AccountApiBoundary($container->get(AccountTransport::class), $responses, $policy));
