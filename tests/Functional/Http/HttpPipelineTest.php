<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use App\Adapter\Persistence\Account\AccountSettings;
use Doctrine\DBAL\Connection;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class HttpPipelineTest
 */
final class HttpPipelineTest extends TestCase
{
    /**
     * Serves a public shell when the frontend is built
     */
    public function testRootServesPublicShell(): void
    {
        $response = $this->appWithShell()->handle(new ServerRequestFactory()->createServerRequest('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-cache', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('<title>Project Slim</title>', (string) $response->getBody());
        self::assertStringNotContainsString('data-account-schema', (string) $response->getBody());
    }

    /**
     * Returns uncached readiness before the frontend is built
     */
    public function testRootServesReadinessWithoutShell(): void
    {
        $app = $this->appWithShell(built: false);
        $response = $app->handle(new ServerRequestFactory()->createServerRequest('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/plain; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Fight Slim starter is ready.', (string) $response->getBody());
    }

    /**
     * Serves the account shell and root-relative assets for an unknown HTML page on the configured origin
     */
    public function testUnknownHtmlPageServesAccountShell(): void
    {
        $app = $this->appWithShell();
        $request = new ServerRequestFactory()->createServerRequest(
            'GET',
            'https://preview.example.test/nested/missing-page',
            ['HTTPS' => 'on']
        )->withHeader('Accept', 'application/json;q=0.5, text/html');

        $response = $app->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString("frame-ancestors 'none'", $response->getHeaderLine('Content-Security-Policy'));
        $html = (string) $response->getBody();
        self::assertStringContainsString('data-account-schema="2"', $html);
        self::assertStringContainsString('src="/build/assets/main-fixture.js"', $html);
        self::assertStringContainsString('href="/build/assets/main-fixture.css"', $html);
    }

    /**
     * Preserves safe responses outside the browser fallback
     */
    #[DataProvider('nonShellRequests')]
    public function testNonPageRequestsKeepSafeResponse(
        string $method,
        string $path,
        string $accept,
        int $status,
        string $allow = ''
    ): void {
        $request = new ServerRequestFactory()->createServerRequest(
            $method,
            'https://preview.example.test'.$path,
            ['HTTPS' => 'on']
        )->withHeader('Accept', $accept);

        $response = $this->appWithShell()->handle($request);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($allow, $response->getHeaderLine('Allow'));
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame([
            'status' => 'fail',
            'data'   => ['message' => $status === 404 ? 'Resource not found.' : 'Method not allowed.']
        ], json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * Supplies routes and representations the browser fallback must not serve
     *
     * @return iterable<string, array{string, string, string, int, 4?: string}>
     */
    public static function nonShellRequests(): iterable
    {
        yield 'JSON' => ['GET', '/nested/missing-page', 'application/json', 404];
        yield 'JSON preferred' => ['GET', '/nested/missing-page', 'text/html;q=0.8, application/json', 404];
        yield 'unsupported method' => ['POST', '/nested/missing-page', 'text/html', 404];
        yield 'prepared API miss' => ['GET', '/api/v1/missing-page', 'text/html', 404];
        yield 'wrong API method' => ['GET', '/api/v1/auth/login', 'text/html', 405, 'POST'];
        yield 'MCP' => ['GET', '/mcp/fixture', 'text/html', 404];
        yield 'missing asset' => ['GET', '/nested/missing.css', 'text/html', 404];
        yield 'build asset namespace' => ['GET', '/build/assets/missing', 'text/html', 404];
        yield 'operational' => ['GET', '/healthz', 'text/html', 404];
    }

    /**
     * Parses a state-changing JSON request before dispatch
     */
    public function testParsesStateChangingJsonRequest(): void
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

    /**
     * Returns a safe client failure for malformed JSON
     */
    public function testMalformedJsonIsSafeClientFailure(): void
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

    /**
     * Returns a safe server error for downstream JSON exceptions
     */
    public function testDownstreamJsonExceptionIsSafeServerError(): void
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

    /**
     * Boots the real request pipeline with private synthetic preview settings and build metadata
     */
    private function appWithShell(bool $built = true): App
    {
        $files = vfsStream::setup('shell', 0700);
        vfsStream::newFile('settings.json', 0600)->withContent(json_encode([
            'origin'       => 'https://preview.example.test',
            'token_key'    => str_repeat('ab', 32),
            'delivery_key' => str_repeat('cd', 32)
        ], JSON_THROW_ON_ERROR))->at($files);
        if ($built) {
            vfsStream::create(['build' => ['.vite' => ['manifest.json' => json_encode([
                'src/main.tsx' => ['file' => 'assets/main-fixture.js', 'css' => ['assets/main-fixture.css']]
            ], JSON_THROW_ON_ERROR)]]], $files);
        }
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $container = $app->getContainer();
        $container['app.public_dir'] = $files->url();
        $container->set(AccountSettings::class, static fn (): AccountSettings => AccountSettings::open($files->url()));
        $container->set(Connection::class, fn (): Connection => $this->createStub(Connection::class));

        return $app;
    }
}
