<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\JsonRequestBodyMiddleware;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Middleware\Psr15\JsonRequestMiddleware;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class JsonRequestBodyMiddlewareTest extends TestCase
{
    public function test_malformed_json_is_classified_before_delegation(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        try {
            $this->middleware()->process($this->request('POST', 'application/json', '{'), $handler);
            self::fail('Expected an invalid request failure');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(400, $failure->status());
        }
    }

    public function test_delegates_parsing_and_preserves_a_downstream_json_exception(): void
    {
        $request = $this->request('POST', 'application/json', '{}');
        $parsedRequest = $request->withParsedBody(['parsed' => true]);
        $parser = $this->createMock(MiddlewareInterface::class);
        $parser->expects(self::once())
            ->method('process')
            ->willReturnCallback(
                static fn (ServerRequestInterface $request, RequestHandlerInterface $next) => $next->handle($parsedRequest)
            );

        $failure = new JsonException();
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->with(self::identicalTo($parsedRequest))
            ->willThrowException($failure);

        try {
            (new JsonRequestBodyMiddleware($parser))->process($request, $handler);
            self::fail('Expected the original downstream failure');
        } catch (JsonException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function test_valid_scalar_json_keeps_the_existing_empty_parsed_body(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->with(self::callback(static fn (ServerRequestInterface $request): bool => $request->getParsedBody() === []))
            ->willReturn((new ResponseFactory())->createResponse());

        $this->middleware()->process($this->request('PATCH', 'application/json; charset=utf-8', 'null'), $handler);
    }

    #[DataProvider('unparsedRequests')]
    public function test_requests_outside_json_parsing_scope_pass_through(string $method, string $contentType): void
    {
        $request = $this->request($method, $contentType, '{');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->with(self::identicalTo($request))
            ->willReturn((new ResponseFactory())->createResponse());

        $this->middleware()->process($request, $handler);
    }

    public static function unparsedRequests(): iterable
    {
        yield 'non-state-changing method' => ['GET', 'application/json'];
        yield 'non-JSON content type' => ['POST', 'text/plain'];
    }

    private function middleware(): JsonRequestBodyMiddleware
    {
        return new JsonRequestBodyMiddleware(new JsonRequestMiddleware());
    }

    private function request(string $method, string $contentType, string $body): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, '/')
            ->withHeader('Content-Type', $contentType)
            ->withBody((new StreamFactory())->createStream($body));
    }
}
