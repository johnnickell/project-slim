<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Action\Web;

use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Action\Web\HomeAction;
use App\Adapter\Http\Responder\Web\HomeResponder;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Templating\TemplateEngine;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * Class HomeActionTest
 */
final class HomeActionTest extends TestCase
{
    private const string MANIFEST = '{"src/main.tsx":{"file":"assets/test.js","css":["assets/test.css"]}}';
    /**
     * Presents the same template with and without the account marker enabled
     */
    #[DataProvider('shellOrigins')]
    public function testShellUsesBuiltEntry(string $path, bool $accountEnabled, string $cacheControl): void
    {
        $templates = $this->createMock(TemplateEngine::class);
        $templates->expects(self::once())->method('render')->with('index.html.twig', [
            'accountEnabled' => $accountEnabled,
            'script'         => 'assets/test.js',
            'styles'         => ['assets/test.css']
        ])->willReturn('<main>Workspace fixture</main>');
        $request = new ServerRequestFactory()->createServerRequest('GET', 'https://preview.example.test'.$path, [
            'HTTPS' => $accountEnabled ? 'on' : 'off'
        ])->withHeader('Accept', 'text/html');

        $response = $this->action(self::MANIFEST, $templates)->handle($request, new Response());

        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame($cacheControl, $response->getHeaderLine('Cache-Control'));
        self::assertSame('<main>Workspace fixture</main>', (string) $response->getBody());
    }

    /**
     * Supplies ordinary public and account page contexts
     *
     * @return iterable<string, array{string, bool, string}>
     */
    public static function shellOrigins(): iterable
    {
        yield 'plain root' => ['/', false, 'no-cache'];
        yield 'prepared preview' => ['/nested/page', true, 'no-store'];
    }

    /**
     * Keeps root readiness when the frontend has not been built or cannot be used
     */
    #[DataProvider('unavailableManifests')]
    public function testRootDoesNotRequireAUsableBuild(?string $manifest): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', '/');
        $response = $this->action($manifest)->handle($request, new Response());

        self::assertSame('Fight Slim starter is ready.', (string) $response->getBody());
        self::assertSame('text/plain; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * Supplies missing or unusable local build metadata
     *
     * @return iterable<string, array{?string}>
     */
    public static function unavailableManifests(): iterable
    {
        yield 'unbuilt' => [null];
        yield 'missing entry' => ['{}'];
        yield 'unusable script' => ['{"src/main.tsx":{"file":"index.html","css":["assets/test.css"]}}'];
        yield 'unusable stylesheet' => ['{"src/main.tsx":{"file":"assets/test.js","css":["index.html"]}}'];
    }

    /**
     * Keeps non-root readiness, unprepared transport and non-page requests out of the shell
     */
    #[DataProvider('unavailablePages')]
    public function testPageIsNotFound(string $path, string $accept, bool $prepared, ?string $manifest): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', 'https://preview.example.test'.$path, [
            'HTTPS' => $prepared ? 'on' : 'off'
        ])->withHeader('Accept', $accept);
        $this->expectException(ResourceNotFound::class);

        $this->action($manifest)->handle($request, new Response());
    }

    /**
     * Supplies requests refused before or after checking frontend readiness
     *
     * @return iterable<string, array{string, string, bool, ?string}>
     */
    public static function unavailablePages(): iterable
    {
        yield 'unbuilt on prepared preview' => ['/nested/page', 'text/html', true, null];
        yield 'unprepared preview' => ['/sign-in', 'text/html', false, self::MANIFEST];
        yield 'reserved namespace' => ['/mcp', 'text/html', true, self::MANIFEST];
        yield 'prefers JSON' => ['/nested/page', 'text/html;q=0.5, application/json', true, self::MANIFEST];
    }

    /**
     * Builds the action against a private virtual manifest
     */
    private function action(?string $manifest, ?TemplateEngine $templates = null): HomeAction
    {
        $root = vfsStream::setup('build', 0700, $manifest === null ? [] : ['manifest.json' => $manifest]);

        return new HomeAction(
            $root->url().'/manifest.json',
            new AccountTransport(static fn (): string => 'https://preview.example.test', static fn (): array => []),
            new HomeResponder($templates ?? $this->createStub(TemplateEngine::class))
        );
    }
}
