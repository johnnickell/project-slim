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
 * Classifies request JSON decoding failures from the shared parser
 */
final readonly class JsonRequestBodyMiddleware implements MiddlewareInterface
{
    /**
     * Constructs JsonRequestBodyMiddleware
     */
    public function __construct(private MiddlewareInterface $parser)
    {
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $next = new class ($handler) implements RequestHandlerInterface {
            private bool $entered = false;

            /**
             * Constructs the request-local handler boundary
             */
            public function __construct(private readonly RequestHandlerInterface $handler)
            {
            }

            /**
             * @inheritDoc
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->entered = true;

                return $this->handler->handle($request);
            }

            /**
             * Reports whether the downstream handler was entered
             */
            public function wasEntered(): bool
            {
                return $this->entered;
            }
        };

        try {
            return $this->parser->process($request, $next);
        } catch (JsonException $failure) {
            if ($next->wasEntered()) {
                throw $failure;
            }

            throw SafeHttpFailure::badRequest();
        }
    }
}
