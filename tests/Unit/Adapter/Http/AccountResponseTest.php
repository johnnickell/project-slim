<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Api\V1\Auth\CsrfAction;
use App\Adapter\Http\Api\V1\Validation\ValidationAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use App\Adapter\Http\Responder\Api\V1\Validation\ValidationResponder;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Security\AccessToken;
use Fight\AccessControl\Application\AccessControl\User\Security\TokenSet;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

/**
 * Class AccountResponseTest
 */
final class AccountResponseTest extends TestCase
{
    private const string COOKIE_FLAGS = '; Path=/api/v1/auth; Secure; HttpOnly; SameSite=Strict';

    /**
     * Projects only access authority in JSON and gives the refresh cookie the selected lifetime
     */
    #[DataProvider('sessionCases')]
    public function testSessionAuthorityStaysOnTheCorrectTransport(bool $remembered, bool $established): void
    {
        $credential = str_repeat('b', 64);
        $accessExpiry = new DateTimeImmutable('2030-01-01T00:15:00Z');
        $tokens = new TokenSet(
            UserId::fromString('1a000000-0000-4000-8000-000000000001'),
            RefreshSessionId::fromString('1a000000-0000-4000-8000-000000000002'),
            RefreshCredential::fromString($credential),
            new DateTimeImmutable('2030-01-02T00:00:00Z'),
            $remembered,
            AccessToken::fromString('fixture.only.signature'),
            $accessExpiry
        );

        $response = $this->authResponder()->session($tokens, $established);

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([
            'status' => 'success',
            'data'   => [
                'access_token' => 'fixture.only.signature',
                'issued_at'    => new DateTimeImmutable('2030-01-01T00:00:00Z')->getTimestamp(),
                'expires_at'   => $accessExpiry->getTimestamp()
            ]
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $cookies = $response->getHeader('Set-Cookie');
        self::assertCount($established ? 2 : 1, $cookies);
        self::assertSame(
            AccountCookies::REFRESH.'='.$credential.self::COOKIE_FLAGS
            .($remembered ? '; Expires=Wed, 02 Jan 2030 00:00:00 GMT' : ''),
            $cookies[0]
        );
        if ($established) {
            self::assertMatchesRegularExpression(
                '/\A'.preg_quote(AccountCookies::NONCE.'=', '/').'[0-9a-f]{64}'.preg_quote(self::COOKIE_FLAGS, '/').'\z/',
                $cookies[1]
            );
        }
    }

    /**
     * Supplies a session-only establishment and a remembered refresh
     *
     * @return iterable<string, array{bool, bool}>
     */
    public static function sessionCases(): iterable
    {
        yield 'browser session establishment' => [false, true];
        yield 'remembered continuation' => [true, false];
    }

    /**
     * Clears account cookies on logout with or without a current session
     */
    #[DataProvider('logoutCases')]
    public function testLogoutClearsExactlyTheOwnedCookies(bool $authorized, int $status, string $challenge): void
    {
        $response = $this->authResponder()->signedOut($authorized);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($challenge, $response->getHeaderLine('WWW-Authenticate'));
        $expired = self::COOKIE_FLAGS.'; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        self::assertSame([
            AccountCookies::REFRESH.'='.$expired,
            AccountCookies::NONCE.'='.$expired
        ], $response->getHeader('Set-Cookie'));
    }

    /**
     * Supplies present and absent logout authority
     *
     * @return iterable<string, array{bool, int, string}>
     */
    public static function logoutCases(): iterable
    {
        yield 'current session' => [true, 200, ''];
        yield 'absent session' => [false, 401, 'Bearer'];
    }

    /**
     * Binds the browser proof to a private nonce without replacing an existing nonce
     */
    public function testCsrfActionEstablishesAndReusesBrowserNonce(): void
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2030-01-01T00:00:00Z'));
        $csrf = new BrowserCsrf(str_repeat('k', 32), $clock);
        $action = new CsrfAction($csrf, $this->authResponder());
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/auth/csrf');

        $issued = $action->handle($request);
        [$cookie] = explode(';', $issued->getHeaderLine('Set-Cookie'));
        $reused = $action->handle($request->withHeader('Cookie', $cookie));
        $data = json_decode((string) $issued->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['data']);
        self::assertIsString($data['data']['proof']);
        $proof = $request->withHeader('X-CSRF-Proof', $data['data']['proof']);

        self::assertFalse($csrf->accepts($proof), 'A proof alone does not identify the browser.');
        self::assertTrue($csrf->accepts($proof->withHeader('Cookie', $cookie)));
        self::assertSame('', $reused->getHeaderLine('Set-Cookie'));
        self::assertSame((string) $issued->getBody(), (string) $reused->getBody());
    }

    /**
     * Exposes only agreed public fields and never exposes invitation authority metadata
     */
    #[DataProvider('publicForms')]
    public function testPublicFormMetadataIsAllowlisted(string $form, array $fields, string $revision): void
    {
        $action = new ValidationAction(new ValidationResponder(new AccountResponder($this->responseFactory())));
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/validations/'.$form);

        $response = $action->handle($request, new Response(), ['form' => $form]);
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['data']);
        self::assertIsArray($data['data']['fields']);

        self::assertSame(1, $data['data']['schema_version']);
        self::assertSame($form, $data['data']['form_name']);
        self::assertSame($revision, $data['data']['revision']);
        self::assertSame($fields, array_keys($data['data']['fields']));
    }

    /**
     * Supplies the browser forms and their public fields
     *
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function publicForms(): iterable
    {
        yield 'login' => [
            'login',
            ['email', 'password'],
            'b7939a8f29566bd994ef23a42d01ce0dfb31ca340bc83e83015bad6432c2ecd3'
        ];
        yield 'activation' => [
            'invitation_activation',
            ['password', 'password_confirmation'],
            'b23c075a716821e418d17ab96cff3090e11691c69ae0841042a45e47c5dca9b3'
        ];
        yield 'request reset' => [
            'password_reset_request',
            ['email'],
            'eeaa73018a35de9cd33bccda252dab5cce8356d47fcd7eebce91e562b4409c23'
        ];
        yield 'complete reset' => [
            'password_reset_completion',
            ['password', 'password_confirmation'],
            'b23c075a716821e418d17ab96cff3090e11691c69ae0841042a45e47c5dca9b3'
        ];
        yield 'change password' => [
            'password_change',
            ['current_password', 'password', 'password_confirmation'],
            '4c3f78ed4ccdecfc9adc7af87cfd96fb2745f44e73edfdbaaadd0e935a58d0aa'
        ];
    }

    /**
     * Refuses an internal form even though it is a known input contract
     */
    public function testInternalSessionSchemaIsNotPublic(): void
    {
        $action = new ValidationAction(new ValidationResponder(new AccountResponder($this->responseFactory())));
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/validations/session');
        $this->expectException(ResourceNotFound::class);

        $action->handle($request, new Response(), ['form' => 'session']);
    }

    /**
     * Constructs the responder with in-memory HTTP messages
     */
    private function authResponder(): AuthResponder
    {
        $responseFactory = $this->responseFactory();

        return new AuthResponder(new AccountResponder($responseFactory), $responseFactory);
    }

    /**
     * Builds the shared response factory
     */
    private function responseFactory(): JSendResponseFactory
    {
        return new JSendResponseFactory(new ResponseFactory(), new StreamFactory());
    }
}
