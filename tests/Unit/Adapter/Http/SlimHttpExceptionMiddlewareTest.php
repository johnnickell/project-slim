<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\SlimHttpExceptionMiddleware;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class SlimHttpExceptionMiddlewareTest extends TestCase
{
    public function test_successful_downstream_response_is_preserved(): void
    {
        $response = (new ResponseFactory())->createResponse(202)->withHeader('X-Result', 'accepted');
        $handler = new class ($response) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        self::assertSame($response, (new SlimHttpExceptionMiddleware())->process($this->request(), $handler));
    }

    public function test_not_found_becomes_an_explicit_safe_failure(): void
    {
        $failure = new HttpNotFoundException($this->request(), 'synthetic-private-routing-detail');

        try {
            (new SlimHttpExceptionMiddleware())->process($this->request(), $this->throwingHandler($failure));
            self::fail('Expected a safe routing failure');
        } catch (SafeHttpFailure $safe) {
            self::assertSame(404, $safe->status());
            self::assertSame('', $safe->getMessage());
        }
    }

    public function test_method_rejection_uses_the_routing_method_list(): void
    {
        $failure = (new HttpMethodNotAllowedException($this->request()))->setAllowedMethods(['GET', 'PATCH']);

        try {
            (new SlimHttpExceptionMiddleware())->process($this->request(), $this->throwingHandler($failure));
            self::fail('Expected a safe routing failure');
        } catch (SafeHttpFailure $safe) {
            self::assertSame(405, $safe->status());
            self::assertSame('GET, PATCH', $safe->metadata()?->allow());
        }
    }

    public function test_unrecognized_native_exception_is_left_to_the_outer_boundary_even_with_a_routing_code(): void
    {
        $failure = new HttpException($this->request(), 'Not a routing decision', 404);
        $this->expectExceptionObject($failure);

        (new SlimHttpExceptionMiddleware())->process($this->request(), $this->throwingHandler($failure));
    }

    private function request(): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest('GET', '/');
    }

    private function throwingHandler(\Throwable $failure): RequestHandlerInterface
    {
        return new class ($failure) implements RequestHandlerInterface {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->failure;
            }
        };
    }
}
