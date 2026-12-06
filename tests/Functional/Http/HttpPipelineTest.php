<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use App\Adapter\Http\IndexAction;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class HttpPipelineTest extends TestCase
{
    public function test_the_root_route_serves_a_supplied_shell(): void
    {
        $response = $this->requestRootWithShell('workspace-shell.html');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-cache', $response->getHeaderLine('Cache-Control'));
        self::assertSame("<!doctype html><title>Workspace fixture</title>\n", (string) $response->getBody());
    }

    public function test_the_root_route_serves_uncached_readiness_without_a_shell(): void
    {
        $response = $this->requestRootWithShell('missing-shell.html');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/plain; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Fight Slim starter is ready.', (string) $response->getBody());
    }

    public function test_a_state_changing_json_request_is_parsed_before_the_route_handles_it(): void
    {
        $app = require sprintf('%s/tests/Fixture/Http/boot.php', dirname(__DIR__, 3));
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/echo')
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream('{"message":"ready"}'));

        $response = $app->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            ['status' => 'success', 'data' => ['message' => 'ready']],
            json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function test_malformed_request_json_is_returned_as_a_safe_client_failure(): void
    {
        $app = require sprintf('%s/tests/Fixture/Http/boot.php', dirname(__DIR__, 3));
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/echo')
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream('{"synthetic-private-request-detail":'));

        $response = $app->handle($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['Content-Type' => ['application/json']], $response->getHeaders());
        self::assertSame(
            ['status' => 'fail', 'data' => ['message' => 'Invalid input.']],
            json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function test_downstream_json_exceptions_are_safe_server_errors_not_bad_requests(): void
    {
        $app = require sprintf('%s/tests/Fixture/Http/boot.php', dirname(__DIR__, 3));

        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/api/fail')
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream('{}'));

        $response = $app->handle($request);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['Content-Type' => ['application/json']], $response->getHeaders());
        self::assertSame(
            ['status' => 'error', 'message' => 'Internal server error.'],
            json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    private function requestRootWithShell(string $shellFile): ResponseInterface
    {
        $root = dirname(__DIR__, 3);
        $app = require $root.'/bootstrap/app.php';
        $app->getContainer()->set(
            IndexAction::class,
            static fn (): IndexAction => new IndexAction($root.'/tests/Fixture/Http/'.$shellFile)
        );

        return $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/'));
    }
}
