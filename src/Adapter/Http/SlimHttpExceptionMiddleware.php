<?php

declare(strict_types=1);

namespace App\Adapter\Http;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;

/**
 * Class SlimHttpExceptionMiddleware
 *
 * Translates native Slim routing failures for the safe HTTP boundary
 */
final readonly class SlimHttpExceptionMiddleware implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (HttpNotFoundException) {
            throw SafeHttpFailure::fromNative(404);
        } catch (HttpMethodNotAllowedException $exception) {
            throw SafeHttpFailure::methodNotAllowed(implode(', ', $exception->getAllowedMethods()));
        }
    }
}
