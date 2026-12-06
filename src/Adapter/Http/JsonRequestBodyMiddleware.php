<?php

declare(strict_types=1);

namespace App\Adapter\Http;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Class JsonRequestBodyMiddleware
 *
 * Parses the starter's JSON request bodies and classifies decoding failures
 */
final readonly class JsonRequestBodyMiddleware implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (
            !in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !str_starts_with($request->getHeaderLine('Content-Type'), 'application/json')
        ) {
            return $handler->handle($request);
        }

        $body = (string) $request->getBody();

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw SafeHttpFailure::badRequest();
        }

        return $handler->handle($request->withParsedBody(is_array($decoded) ? $decoded : []));
    }
}
