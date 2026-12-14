<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Auth\ActivateAction;
use App\Adapter\Http\Api\V1\Auth\LoginAction;
use App\Adapter\Http\Api\V1\Auth\LogoutAction;
use App\Adapter\Http\Api\V1\Auth\RefreshAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use DateInterval;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\RefreshCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\TokenIssuer;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\AuthenticationTokenPolicy;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Auth\Security\TokenEncoder;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class AccountActionTest
 */
final class AccountActionTest extends TestCase
{
    private const string EMAIL = 'operator@example.test';
    private const string PASSWORD = 'synthetic password fixture';
    private const string ACCESS = 'fixture.only.signature';
    private const string FLAGS = '; Path=/api/v1/auth; Secure; HttpOnly; SameSite=Strict';

    /**
     * Maps checked input to the package and only establishes cookies for admitted credentials
     */
    #[DataProvider('establishmentCases')]
    public function testAccountEstablishment(bool $activation, bool $admitted, bool $remember): void
    {
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $email = EmailAddress::fromString(self::EMAIL);
        $user = User::invite(UserId::generate(), $email, $now);
        $hash = PasswordHash::fromString(password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]));
        $password = $admitted || $activation ? self::PASSWORD : 'different synthetic input';
        $activationProof = str_repeat('a', 64);
        $issued = $this->successor();
        $users = $this->createMock(UserRepository::class);
        $grants = $this->createMock(ActivationGrantRepository::class);
        $hasher = $this->createMock(PasswordHasher::class);
        $validator = $this->createMock(PasswordValidator::class);
        $throttle = $this->createStub(LoginThrottle::class);
        $throttle->method('allows')->willReturn(true);
        $users->expects($admitted ? self::once() : self::never())
            ->method('replaceAuthenticationAuthorityAndAddRefreshSession')->willReturn(true);
        $grants->expects($activation && $admitted ? self::once() : self::never())->method('replace')->willReturn(true);
        if ($activation) {
            $users->expects(self::once())->method('getById')->with($user->getId())->willReturn($user);
            $grants->method('getLatestByUserId')->willReturn(ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $user->getId(),
                ActivationCredential::fromString($activationProof),
                $now,
                $now->modify('+1 day'),
                $email,
                'synthetic encrypted material'
            ));
            $hasher->expects($admitted ? self::once() : self::never())->method('hash')
                ->with(self::PASSWORD)->willReturn($hash->toString());
            $input = [
                'user_id'    => $user->getId()->toString(),
                'credential' => $admitted ? $activationProof : str_repeat('b', 64),
                'password'   => $password
            ];
        } else {
            $user->activate($hash, $now);
            $users->expects(self::once())->method('getByEmail')->with($email)->willReturn($user);
            $validator->expects(self::once())->method('validate')
                ->with($password, $hash->toString())->willReturn($admitted);
            $input = ['email' => self::EMAIL, 'password' => $password, 'remember' => $remember];
        }
        $authentication = new UserAuthentication(
            $users,
            $grants,
            $this->transaction(),
            $this->clock($now),
            $throttle,
            $this->generator($issued),
            $hasher,
            $validator,
            $this->issuer($this->policy()),
            $hash,
            $this->createStub(EventDispatcher::class)
        );
        $responder = $this->responder();
        $action = match ($activation) {
            true  => new ActivateAction($authentication, $responder),
            false => new LoginAction($authentication, $responder)
        };
        $request = new ServerRequestFactory()->createServerRequest('POST', '/')
            ->withAttribute(AccountInput::class, $input);
        if (!$admitted) {
            $this->expectException(AuthenticationRequired::class);
        }

        $response = $action->handle($request);

        $this->assertSession($response, $issued, $remember, true);
    }

    /**
     * Supplies establishment outcomes through each Action
     *
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function establishmentCases(): iterable
    {
        yield 'activation creates a browser session' => [true, true, false];
        yield 'activation denies nonmatching proof' => [true, false, false];
        yield 'login preserves opt-in to remembered session' => [false, true, true];
        yield 'login denies rejected password' => [false, false, false];
    }

    /**
     * Refreshes or clears only the cookie-selected session and leaves cookies untouched on bounded conflict
     */
    #[DataProvider('continuationCases')]
    public function testAccountContinuation(bool $logout, string $authority, int $status): void
    {
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $user = User::invite(UserId::generate(), EmailAddress::fromString(self::EMAIL), $now);
        $user->activate(PasswordHash::fromString(password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4])), $now);
        $presented = RefreshCredential::fromString(str_repeat('d', 64));
        $issued = $this->successor();
        $policy = $this->policy();
        $issuer = $this->issuer($policy);
        $session = $issuer->startSession($user, $presented, $now, false);
        $users = $this->createStub(UserRepository::class);
        $users->method('getById')->willReturn($user);
        $storage = $this->createMock(RefreshSessionRepository::class);
        $storage->expects($authority === 'missing' ? self::never() : self::once())->method('getByCredential')
            ->with($presented)->willReturn($authority === 'current' ? $session : null);
        if ($authority === 'advanced') {
            $advanced = $session->rotate($issued, $now, $now->modify('+1 day'));
            $storage->method('getByUsedCredential')->with($presented)->willReturn($advanced);
            $this->expectException(StateConflict::class);
        }
        $storage->expects($authority === 'current' ? self::once() : self::never())->method('replace')->with(
            $session,
            self::callback(static fn (RefreshSession $replacement): bool =>
                $logout ? $replacement->isRevoked() : $replacement->matchesCredential($issued))
        )->willReturn(true);
        $sessions = new SessionLifecycle(
            $users,
            $storage,
            new SessionRevocationService($storage),
            $this->transaction(),
            $this->clock($now),
            $this->generator($issued),
            $issuer,
            $policy,
            $this->createStub(EventDispatcher::class)
        );
        $responder = $this->responder();
        $action = $logout ? new LogoutAction($sessions, $responder) : new RefreshAction($sessions, $responder);
        $request = new ServerRequestFactory()->createServerRequest('POST', '/');
        if ($authority !== 'missing') {
            $request = $request->withHeader('Cookie', AccountCookies::REFRESH.'='.$presented->toString());
        }

        $response = $action->handle($request);

        if (!$logout && $status === 200) {
            $this->assertSession($response, $issued, false, false);

            return;
        }
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($status === 401 ? 'Bearer' : '', $response->getHeaderLine('WWW-Authenticate'));
        $expired = '='.self::FLAGS.'; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        self::assertSame([
            AccountCookies::REFRESH.$expired,
            AccountCookies::NONCE.$expired
        ], $response->getHeader('Set-Cookie'));
    }

    /**
     * Supplies browser session authority outcomes
     *
     * @return iterable<string, array{bool, string, int}>
     */
    public static function continuationCases(): iterable
    {
        yield 'refresh rotates current authority without changing nonce' => [false, 'current', 200];
        yield 'refresh denies missing cookie' => [false, 'missing', 401];
        yield 'refresh denies unknown credential' => [false, 'unknown', 401];
        yield 'refresh reports bounded conflict' => [false, 'advanced', 409];
        yield 'logout revokes current authority' => [true, 'current', 200];
        yield 'logout clears cookies with no supplied authority' => [true, 'missing', 401];
        yield 'logout clears cookies with unknown authority' => [true, 'unknown', 401];
    }

    /**
     * Checks the Action's authority projection and browser cookie lifetime
     */
    private function assertSession(
        ResponseInterface $response,
        RefreshCredential $issued,
        bool $remember,
        bool $established
    ): void {
        $expiration = $remember ? '; Expires=Thu, 31 Jan 2030 00:00:00 GMT' : '';
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([
            'status' => 'success',
            'data'   => ['access_token' => self::ACCESS, 'issued_at' => 1893456000, 'expires_at' => 1893456900]
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $cookies = $response->getHeader('Set-Cookie');
        self::assertCount($established ? 2 : 1, $cookies);
        self::assertSame(
            AccountCookies::REFRESH.'='.$issued->toString().self::FLAGS.$expiration,
            $cookies[0]
        );
        if ($established) {
            self::assertStringStartsWith(AccountCookies::NONCE.'=', $cookies[1]);
        }
    }

    /**
     * Runs the package operation without opening a real storage transaction
     */
    private function transaction(): TransactionalUnitOfWork
    {
        $transaction = $this->createStub(TransactionalUnitOfWork::class);
        $transaction->method('commitTransactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation()
        );

        return $transaction;
    }

    /**
     * Fixes the request time
     */
    private function clock(DateTimeImmutable $now): Clock
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($now);

        return $clock;
    }

    /**
     * Supplies deterministic local credential authority
     */
    private function successor(): RefreshCredential
    {
        return RefreshCredential::fromString(str_repeat('c', 64));
    }

    /**
     * Returns the fixed successor from the public generation seam
     */
    private function generator(RefreshCredential $issued): RefreshCredentialGenerator
    {
        $generator = $this->createStub(RefreshCredentialGenerator::class);
        $generator->method('generate')->willReturn($issued);

        return $generator;
    }

    /**
     * Supplies the intervals needed to observe cookie and conflict behavior
     */
    private function policy(): AuthenticationTokenPolicy
    {
        return new AuthenticationTokenPolicy(
            new DateInterval('PT15M'),
            new DateInterval('PT30M'),
            new DateInterval('P1D'),
            new DateInterval('P1D'),
            new DateInterval('P30D'),
            new DateInterval('PT5S')
        );
    }

    /**
     * Returns a real issuer backed by synthetic access encoding
     */
    private function issuer(AuthenticationTokenPolicy $policy): TokenIssuer
    {
        $encoder = $this->createStub(TokenEncoder::class);
        $encoder->method('encode')->willReturn(self::ACCESS);

        return new TokenIssuer($encoder, $policy);
    }

    /**
     * Constructs the actual HTTP projection with in-memory responses
     */
    private function responder(): AuthResponder
    {
        $responseFactory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());

        return new AuthResponder(new AccountResponder($responseFactory), $responseFactory);
    }
}
