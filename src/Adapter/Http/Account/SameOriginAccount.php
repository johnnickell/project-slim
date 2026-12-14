<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Class SameOriginAccount
 */
final class SameOriginAccount implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!AccountApiBoundary::includes($request)) {
            return $handler->handle($request);
        }

        $origin = $request->getHeader('Origin');
        $site = $request->getHeader('Sec-Fetch-Site');
        if (
            ($origin !== [] || in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true))
            && $origin !== [$request->getAttribute(AccountTransport::class)]
            || ($site !== [] && $site !== ['same-origin'])
            || ($request->hasHeader('Sec-Fetch-Mode')
                && !in_array($request->getHeader('Sec-Fetch-Mode'), [['cors'], ['same-origin']], true))
            || ($request->hasHeader('Sec-Fetch-Dest') && $request->getHeader('Sec-Fetch-Dest') !== ['empty'])
            || $request->hasHeader('Sec-Fetch-User') || $request->hasHeader('X-HTTP-Method-Override')
            || $request->hasHeader('X-Method-Override')
            || ($request->getUri()->getQuery() !== '' && !(
                $request->getMethod() === 'GET' && in_array($request->getUri()->getPath(), [
                    '/api/v1/me/sessions', '/api/v1/roles', '/api/v1/permissions', '/api/v1/users'
                ], true)
            ))
        ) {
            throw SafeHttpFailure::fromNative(403);
        }

        try {
            return $handler->handle($request);
        } catch (AuthenticationRequired) {
            throw SafeHttpFailure::authenticationRequired('Bearer');
        }
    }
}
