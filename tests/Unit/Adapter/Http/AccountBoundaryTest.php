<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Account\AccountApiBoundary;
use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountMutationGuard;
use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Account\SameOriginAccount;
use App\Adapter\Persistence\Account\PostgresLoginThrottle;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

/**
 * Class AccountBoundaryTest
 */
final class AccountBoundaryTest extends TestCase
{
    private const string HOST = 'preview.example.test';
    private const string ORIGIN = 'https://'.self::HOST;

    /**
     * Applies privacy to successful account shell responses without affecting other pages
     */
    public function testShellHeadersDoNotSpillIntoOtherRoutes(): void
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturnOnConsecutiveCalls(
            new Response(200)->withHeader('Content-Type', 'text/html; charset=UTF-8'),
            new Response(404)->withHeader('Content-Type', 'application/json')
        );
        $boundary = $this->boundary();
        $shell = $boundary->process($this->request('GET', '/nested/page'), $handler);
        $other = $boundary->process($this->request('GET', '/api/v10/other'), $handler);

        self::assertSame('no-referrer', $shell->getHeaderLine('Referrer-Policy'));
        self::assertSame('DENY', $shell->getHeaderLine('X-Frame-Options'));
        $this->assertBrowserPolicy($shell);
        self::assertFalse($other->hasHeader('Referrer-Policy'));
        self::assertFalse($other->hasHeader('Content-Security-Policy'));
    }

    /**
     * Declines to invoke the API outside the prepared account transport
     */
    public function testUnpreparedTransportIsDeniedWithoutDispatch(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');
        $request = $this->request('GET', '/api/v1/me');

        $response = $this->boundary(null)->process($request, $handler);

        self::assertSame(403, $response->getStatusCode());
        $this->assertBrowserPolicy($response);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $response->getHeaderLine('X-Correlation-ID'));
    }

    /**
     * Supplies the configured origin to the downstream policy and preserves a valid request identifier
     */
    public function testTrustedTransportPassesOriginAndKeepsCorrelation(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $origin = $request->getAttribute(AccountTransport::class);

                return new Response(204)->withHeader('Observed-Origin', is_string($origin) ? $origin : 'missing');
            }
        };
        $identifier = '1a2b3c4d5e6f000000000000000000ab';
        $request = $this->request('GET', '/api/v1/me')->withHeader('X-Correlation-ID', $identifier);

        $response = $this->boundary()->process($request, $handler);

        self::assertSame(204, $response->getStatusCode());
        $this->assertBrowserPolicy($response);
        self::assertSame(self::ORIGIN, $response->getHeaderLine('Observed-Origin'));
        self::assertSame($identifier, $response->getHeaderLine('X-Correlation-ID'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * Contains unexpected downstream failure without returning internal diagnostics
     */
    public function testUnexpectedFailureReturnsRedactedFallback(): void
    {
        $diagnostic = 'Storage fixture diagnostic';
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willThrowException(new RuntimeException($diagnostic));

        $response = $this->boundary()->process($this->request('GET', '/api/v1/me'), $handler);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString($diagnostic, (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertBrowserPolicy($response);
    }

    /**
     * Checks the adopted browser restrictions without persisting a local transport policy
     */
    private function assertBrowserPolicy(ResponseInterface $response): void
    {
        self::assertSame(
            "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; "
            ."img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'none'; "
            ."form-action 'none'; frame-ancestors 'none'",
            $response->getHeaderLine('Content-Security-Policy')
        );
        self::assertSame('camera=(), microphone=(), geolocation=(), payment=(), usb=()', $response->getHeaderLine('Permissions-Policy'));
        self::assertSame('same-origin', $response->getHeaderLine('Cross-Origin-Opener-Policy'));
        self::assertSame('same-origin', $response->getHeaderLine('Cross-Origin-Resource-Policy'));
        self::assertFalse($response->hasHeader('Strict-Transport-Security'));
    }

    /**
     * Rejects a mutation without the required same-origin context before invoking the Action
     */
    public function testMutationWithoutOriginIsRefusedBeforeDispatch(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');
        $request = $this->request('POST', '/api/v1/auth/logout')->withAttribute(AccountTransport::class, self::ORIGIN);

        try {
            new SameOriginAccount()->process($request, $handler);
            self::fail('A mutation without an Origin must be refused.');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(403, $failure->status());
        }
    }

    /**
     * Dispatches mutations only after validated input, browser proof and endpoint admission
     */
    #[DataProvider('mutationAdmission')]
    public function testMutationAdmissionFailsClosed(string $state, int $status, ?int $retryAfter): void
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2030-01-01T00:00:00Z'));
        $csrf = new BrowserCsrf(str_repeat('k', 32), $clock);
        $db = $this->createStub(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (Closure $admit): mixed => $admit($db));
        $db->method('fetchOne')->willReturn($state === 'limit' ? 300 : 0);
        $opened = false;
        $throttle = new PostgresLoginThrottle(static function () use ($db, $state, &$opened): Connection {
            $opened = true;
            if ($state === 'unavailable') {
                throw new RuntimeException('An internal storage diagnostic');
            }

            return $db;
        }, str_repeat('t', 32), $clock);
        $guard = new AccountMutationGuard($csrf, $throttle, 'logout');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($status === 204 ? self::once() : self::never())->method('handle')->willReturn(new Response(204));
        $nonce = str_repeat('a', 64);
        $request = $this->request('POST', '/api/v1/auth/logout')->withHeader('Cookie', AccountCookies::NONCE.'='.$nonce);
        if ($state !== 'missing input') {
            $request = $request->withAttribute(AccountInput::class, []);
        }
        if ($state !== 'missing proof') {
            $request = $request->withHeader('X-CSRF-Proof', $csrf->issue($nonce)['proof']);
        }

        try {
            self::assertSame($status, $guard->process($request, $handler)->getStatusCode());
        } catch (SafeHttpFailure $failure) {
            self::assertSame($status, $failure->status());
            self::assertSame($retryAfter, $failure->metadata()?->retryAfterSeconds());
            self::assertSame('', $failure->getMessage());
        }

        self::assertSame($status !== 403, $opened);
    }

    /**
     * Supplies guard decisions and their safe retry metadata
     *
     * @return iterable<string, array{string, int, int|null}>
     */
    public static function mutationAdmission(): iterable
    {
        yield 'unvalidated input spends no budget' => ['missing input', 403, null];
        yield 'missing proof spends no budget' => ['missing proof', 403, null];
        yield 'admission exhausted' => ['limit', 429, 900];
        yield 'admission storage failure' => ['unavailable', 503, 60];
        yield 'valid request reaches the action' => ['accepted', 204, null];
    }

    /**
     * Keeps authentication challenges scoped to the account API
     */
    public function testApiAuthenticationFailureAddsBearerChallenge(): void
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willThrowException(new AuthenticationRequired());
        $request = $this->request('GET', '/api/v1/me')->withAttribute(AccountTransport::class, self::ORIGIN);

        try {
            new SameOriginAccount()->process($request, $handler);
            self::fail('The missing principal must be reported as unauthenticated.');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(401, $failure->status());
            self::assertSame('Bearer', $failure->metadata()?->challenge());
        }
    }

    /**
     * Builds the account middleware with an in-memory HTTP factory
     */
    private function boundary(?string $origin = self::ORIGIN): AccountApiBoundary
    {
        return new AccountApiBoundary(
            new AccountTransport(static fn (): ?string => $origin, static fn (): array => []),
            new JSendResponseFactory(new ResponseFactory(), new StreamFactory()),
            new SafeHttpErrorPolicy()
        );
    }

    /**
     * Constructs a request with trusted server parameters, independent of any actual server
     */
    private function request(string $method, string $path): ServerRequestInterface
    {
        return new ServerRequestFactory()->createServerRequest($method, $path, ['HTTPS' => 'on'])
            ->withHeader('Host', self::HOST);
    }
}
