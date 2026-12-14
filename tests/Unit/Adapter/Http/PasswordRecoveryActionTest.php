<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Auth\CompletePasswordResetAction;
use App\Adapter\Http\Api\V1\Auth\RequestPasswordResetAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Closure;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class PasswordRecoveryActionTest
 */
final class PasswordRecoveryActionTest extends TestCase
{
    private const string EMAIL = 'fixture@example.test';

    /**
     * Returns the same acknowledgment if a reset request is processed or loses its current generation
     */
    #[DataProvider('resetRequestCases')]
    public function testResetAcknowledgmentDoesNotExposeAuthority(string $email, bool $conflict, int $status): void
    {
        $commands = $this->createMock(CommandBus::class);
        $commands->expects($status === 400 ? self::never() : self::once())->method('execute')
            ->willReturnCallback(static function (RequestPasswordReset $command) use ($conflict): void {
                self::assertSame(self::EMAIL, $command->getEmail()->canonical());
                if ($conflict) {
                    throw new StateConflict('Stale fixture');
                }
            });
        $request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/auth/password-reset')
            ->withAttribute(AccountInput::class, ['email' => $email]);
        $action = new RequestPasswordResetAction($commands, $this->responder());
        if ($status === 400) {
            $this->expectException(SafeHttpFailure::class);
        }

        $response = $action->handle($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'success', 'data' => ['accepted' => true]], json_decode(
            (string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Supplies input admission and uniform acknowledgment cases
     *
     * @return iterable<array{string, bool, int}>
     */
    public static function resetRequestCases(): iterable
    {
        yield [self::EMAIL, false, 200];
        yield [self::EMAIL, true, 200];
        yield ['invalid email', false, 400];
    }

    /**
     * Maps completed recovery to a safe result without starting or replacing this browser's session
     */
    public function testResetCompletionDoesNotIssueCredentials(): void
    {
        $at = new DateTimeImmutable('2030-01-02T12:00:00Z');
        $email = EmailAddress::fromString(self::EMAIL);
        $user = User::invite(UserId::generate(), $email, $at);
        $hash = PasswordHash::fromString(password_hash('synthetic fixture', PASSWORD_BCRYPT, ['cost' => 4]));
        $user->activate($hash, $at);
        $credential = PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
        $grant = PasswordResetGrant::issue(
            $user->getId(), $credential, $at, $at->modify('+1 hour'), $email, 'fixture-material', $user->getRecoveryAuthority()
        );
        $users = $this->createStub(UserRepository::class);
        $users->method('getById')->willReturn($user);
        $users->method('validateRecoveryAuthority')->willReturn(true);
        $users->method('replaceAuthenticationAuthority')->willReturn(true);
        $grants = $this->createMock(PasswordResetGrantRepository::class);
        $grants->method('getLatestByUserId')->willReturn($grant);
        $grants->expects(self::once())->method('replace')->with(
            $grant,
            self::callback(static fn (PasswordResetGrant $next): bool => $next->isConsumed())
        )->willReturn(true);
        $hasher = $this->createStub(PasswordHasher::class);
        $hasher->method('hash')->willReturn($hash->toString());
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($at);
        $work = $this->createStub(TransactionalUnitOfWork::class);
        $work->method('commitTransactional')->willReturnCallback(static fn (Closure $operation): mixed => $operation());
        $action = new CompletePasswordResetAction(new PasswordManagement(
            $users, $grants, new SessionRevocationService($this->createStub(RefreshSessionRepository::class)),
            $work, $clock, $hasher, $this->createStub(PasswordValidator::class), $hash, $this->createStub(EventDispatcher::class)
        ), $this->responder());
        $request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/auth/password-reset/complete')
            ->withAttribute(AccountInput::class, [
                'user_id' => $user->getId()->toString(), 'credential' => $credential->toString(), 'password' => 'synthetic fixture'
            ]);
        $response = $action->handle($request);
        self::assertSame(['status' => 'success', 'data' => ['completed' => true]], json_decode(
            (string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR
        ));
        self::assertFalse($response->hasHeader('Set-Cookie'));
    }

    /**
     * Constructs the responder with in-memory HTTP messages
     */
    private function responder(): AuthResponder
    {
        $responseFactory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());

        return new AuthResponder(new AccountResponder($responseFactory), $responseFactory);
    }
}
