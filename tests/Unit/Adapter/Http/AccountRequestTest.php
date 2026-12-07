<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\AccountForm;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Account\SameOriginAccount;
use App\Adapter\Http\IndexAction;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

/**
 * Class AccountRequestTest
 */
final class AccountRequestTest extends TestCase
{
    private const string ORIGIN = 'https://preview.example.test';

    /**
     * Recognizes the configured direct server or checkout relay and denies plain alternate transport
     *
     * @param array<string, string> $server
     * @param list<string> $relays
     */
    #[DataProvider('transportCases')]
    public function testAccountTransport(string $host, array $server, array $relays, bool $accepted): void
    {
        $transport = new AccountTransport(static fn (): string => self::ORIGIN, static fn (): array => $relays);
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me', $server)
            ->withHeader('Host', $host);

        self::assertSame($accepted ? self::ORIGIN : null, $transport->origin($request));
    }

    /**
     * Supplies legitimate and mismatched transport contexts
     *
     * @return iterable<string, array{string, array<string, string>, list<string>, bool}>
     */
    public static function transportCases(): iterable
    {
        yield 'direct' => ['preview.example.test', ['HTTPS' => 'on'], [], true];
        yield 'relay' => ['preview.example.test', ['REMOTE_ADDR' => '192.0.2.9'], ['192.0.2.9'], true];
        yield 'http loopback' => ['preview.example.test', ['REMOTE_ADDR' => '127.0.0.1'], ['192.0.2.9'], false];
        yield 'http untrusted peer' => ['preview.example.test', ['REMOTE_ADDR' => '192.0.2.10'], ['192.0.2.9'], false];
        yield 'unexpected host' => ['other.example.test', ['HTTPS' => 'on'], [], false];
    }

    /**
     * Keeps readiness independent of both the account settings and relay lookup
     */
    public function testPlainLoopbackDoesNotResolveAccountConfiguration(): void
    {
        $unexpected = static fn (): never => self::fail('Loopback readiness must not resolve account transport.');
        $transport = new AccountTransport($unexpected, $unexpected);
        $request = new ServerRequestFactory()->createServerRequest('GET', 'http://localhost/', [
            'REMOTE_ADDR' => '127.0.0.1'
        ]);

        self::assertNull($transport->origin($request));
    }

    /**
     * Rejects unsupported forwarding metadata even on a matching direct transport
     */
    public function testForwardingMetadataIsNotAcceptedOnDirectTransport(): void
    {
        $transport = new AccountTransport(static fn (): string => self::ORIGIN, static fn (): array => []);
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me', ['HTTPS' => 'on'])
            ->withHeader('Host', 'preview.example.test');

        self::assertSame(self::ORIGIN, $transport->origin($request));
        self::assertNull($transport->origin($request->withHeader('X-Forwarded-Proto', 'https')));
    }

    /**
     * Presents the shell with account boot enabled only on trusted transport
     */
    public function testAccountShellIsScopedToPreparedTransport(): void
    {
        $shell = '<div id="root"></div>';
        $root = vfsStream::setup('web', 0700, ['index.html' => $shell]);
        $transport = new AccountTransport(static fn (): string => self::ORIGIN, static fn (): array => []);
        $action = new IndexAction($root->url().'/index.html', $transport);
        $factory = new ServerRequestFactory();
        $public = $action->handle($factory->createServerRequest('GET', '/'), new Response());
        $account = $action->handle(
            $factory->createServerRequest('GET', '/sign-in', ['HTTPS' => 'on'])->withHeader('Host', 'preview.example.test'),
            new Response()
        );

        self::assertSame($shell, (string) $public->getBody());
        self::assertSame('no-cache', $public->getHeaderLine('Cache-Control'));
        self::assertSame('<div id="root" data-account-schema="2"></div>', (string) $account->getBody());
        self::assertSame('no-store', $account->getHeaderLine('Cache-Control'));
    }

    /**
     * Reports readiness without a frontend build
     */
    public function testUnbuiltShellFallsBackToPlainReadiness(): void
    {
        $root = vfsStream::setup('web');
        $request = new ServerRequestFactory()->createServerRequest('GET', '/');
        $response = new IndexAction($root->url().'/missing.html')->handle($request, new Response());

        self::assertSame('Fight Slim starter is ready.', (string) $response->getBody());
        self::assertSame('text/plain; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * Leaves non-account requests untouched by the account-only origin check
     */
    public function testOriginCheckDoesNotInterceptPublicRoutes(): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', '/');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')
            ->with(self::identicalTo($request))->willReturn(new Response(204));

        self::assertSame(204, new SameOriginAccount()->process($request, $handler)->getStatusCode());
    }

    /**
     * Hides the account shell before any filesystem read on an unprepared origin
     */
    public function testAccountPageRequiresPreparedTransport(): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', '/sign-in');
        $this->expectException(ResourceNotFound::class);

        new IndexAction('unused-build-path')->handle($request, new Response());
    }

    /**
     * Finds only the requested cookie among browser preferences
     */
    public function testUnrelatedCookiesDoNotCountAsRefreshAuthority(): void
    {
        $request = $this->request('{}')->withHeader('Cookie', 'theme=dark');

        self::assertNull(AccountCookies::read($request, AccountCookies::REFRESH));
    }

    /**
     * Rejects ambiguous or malformed refresh cookies rather than treating them as absent
     */
    #[DataProvider('invalidRefreshCookies')]
    public function testRefreshCookieMustBeUnambiguous(string $header): void
    {
        $request = $this->request('{}')->withHeader('Cookie', $header);
        $this->expectException(SafeHttpFailure::class);

        AccountCookies::read($request, AccountCookies::REFRESH);
    }

    /**
     * Supplies unsupported cookie headers
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidRefreshCookies(): iterable
    {
        $field = AccountCookies::REFRESH.'=';
        yield 'malformed value' => [$field.'not-a-credential'];
        yield 'duplicate value' => [$field.str_repeat('a', 64).'; '.$field.str_repeat('a', 64)];
    }

    /**
     * Stops before dispatch if the body stream makes no progress without reaching EOF
     */
    public function testIncompleteStreamIsRefusedWithoutDispatch(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('read')->willReturn('');
        $stream->method('eof')->willReturn(false);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $this->expectException(SafeHttpFailure::class);

        new AccountInput(AccountForm::SESSION)->process($this->request('{}')->withBody($stream), $handler);
    }

    /**
     * Requires the declared JSON transport before attempting to read a body
     */
    public function testUnsupportedMediaTypeIsRefusedWithoutReading(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects(self::never())->method('read');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $request = $this->request('{}')->withHeader('Content-Type', 'text/plain')->withBody($stream);

        try {
            new AccountInput(AccountForm::SESSION)->process($request, $handler);
            self::fail('Account inputs require a JSON media type.');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(415, $failure->status());
        }
    }

    /**
     * Accepts a scoped proof until its exact expiry, then refuses it
     */
    public function testCsrfProofExpiresAtItsAdvertisedDeadline(): void
    {
        $clock = new class(new DateTimeImmutable('2030-04-01T00:00:00Z')) implements Clock {
            public function __construct(public DateTimeImmutable $at)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->at;
            }
        };
        $csrf = new BrowserCsrf(str_repeat('k', 32), $clock);
        $nonce = str_repeat('a', 64);
        $issued = $csrf->issue($nonce);
        $request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/auth/refresh')
            ->withHeader('Cookie', AccountCookies::NONCE.'='.$nonce)
            ->withHeader('X-CSRF-Proof', $issued['proof']);

        self::assertTrue($csrf->accepts($request));
        $clock->at = new DateTimeImmutable('@'.$issued['expires_at']);
        self::assertFalse($csrf->accepts($request));
    }

    /**
     * Passes only the declared refresh inputs to the matched handler
     */
    public function testValidEmptySessionInputReachesHandler(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response($request->getAttribute(AccountInput::class) === [] ? 204 : 500);
            }
        };

        self::assertSame(204, new AccountInput(AccountForm::SESSION)->process($this->request('{}'), $handler)->getStatusCode());
    }

    /**
     * Rejects even otherwise valid input if duplicate-key detection fails
     */
    public function testDuplicateKeyScanFailureIsRejectedBeforeDispatch(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $input = new AccountInput(
            AccountForm::SESSION,
            static fn (string $pattern, string $body, ?array &$matches): false => false
        );

        try {
            $input->process($this->request('{}'), $handler);
            self::fail('A failed scan must not bypass validation.');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(400, $failure->status());
        }
    }

    /**
     * Rejects malformed or unsupported input before dispatch
     */
    #[DataProvider('invalidLoginInputs')]
    public function testRejectsInvalidLoginInput(string $body): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');
        $this->expectException(SafeHttpFailure::class);

        new AccountInput(AccountForm::LOGIN)->process($this->request($body), $handler);
    }

    /**
     * Supplies malformed or noncanonical JSON input shapes
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidLoginInputs(): iterable
    {
        yield 'wrong container' => ['[]'];
        yield 'numeric form key' => ['{"0":"unexpected"}'];
        yield 'numeric rather than Boolean value' => ['{"remember":1}'];
        yield 'wrong field type' => ['{"email":"synthetic@example.test","password":"synthetic fixture","remember":"false"}'];
        yield 'duplicate' => ['{"email":"synthetic@example.test","password":"synthetic fixture","remember":true,"remember":false}'];
        yield 'malformed' => ['{"missing":'];
    }

    /**
     * Stops oversized bodies at the request boundary, before invoking the Action
     */
    public function testOversizedBodyIsRefusedWithoutDispatch(): void
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        try {
            new AccountInput(AccountForm::SESSION)->process($this->request(str_repeat(' ', 65537)), $handler);
            self::fail('The body limit must apply before decoding.');
        } catch (SafeHttpFailure $failure) {
            self::assertSame(413, $failure->status());
        }
    }

    /**
     * Distinguishes malformed form values from a complete activation input
     *
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('activationValidationCases')]
    public function testActivationRequiresAllDeclaredProofAndPasswordFields(array $overrides): void
    {
        $valid = [
            'user_id'               => '1a000000-0000-4000-8000-000000000011',
            'credential'            => str_repeat('b', 64),
            'password'              => 'synthetic password',
            'password_confirmation' => 'synthetic password'
        ];
        if ($overrides !== []) {
            $this->expectException(SafeHttpFailure::class);
        }

        self::assertSame($valid, AccountForm::ACTIVATION->validate(array_replace($valid, $overrides)));
    }

    /**
     * Supplies valid and invalid shapes without contacting the activation endpoint
     *
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function activationValidationCases(): iterable
    {
        yield 'complete form' => [[]];
        yield 'extra field' => [['extra' => 'unused']];
        yield 'short password' => [['password' => 'short']];
        yield 'different confirmation' => [['password_confirmation' => 'different synthetic password']];
        yield 'invalid credential encoding' => [['credential' => str_repeat('x', 64)]];
        yield 'invalid identifier type' => [['user_id' => false]];
    }

    /**
     * Preserves remember as a Boolean for the login Action
     */
    public function testValidatedLoginPreservesExplicitNonPersistentChoice(): void
    {
        $input = ['email' => 'synthetic@example.test', 'password' => 'synthetic fixture', 'remember' => false];

        self::assertSame($input, AccountForm::LOGIN->validate($input));
    }

    /**
     * Constructs an in-memory JSON request
     */
    private function request(string $body): ServerRequestInterface
    {
        return new ServerRequestFactory()->createServerRequest('POST', '/api/v1/auth/login')
            ->withHeader('Content-Type', 'application/json')->withBody(new StreamFactory()->createStream($body));
    }
}
