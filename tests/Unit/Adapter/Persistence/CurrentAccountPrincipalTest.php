<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Account\ChangePasswordAction;
use App\Adapter\Http\Account\CurrentPrincipalAction;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteFirstAdminRole;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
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
use Fight\Common\Application\Auth\Security\TokenDecoder;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use UnexpectedValueException;

/**
 * Class CurrentAccountPrincipalTest
 */
final class CurrentAccountPrincipalTest extends TestCase
{
    private const string USER = '1a000000-0000-4000-8000-000000000001';
    private const string SESSION = '1a000000-0000-4000-8000-000000000002';
    private const string ROLE = '1a000000-0000-4000-8000-000000000003';
    private const string CREATED = '2030-01-01T00:00:00.000000Z';
    private const string NOW = '2030-01-01T00:05:00.000000Z';

    /**
     * Projects only the assigned public fields from current authority
     */
    public function testAdmittedPrincipalContainsOnlyItsPublicFields(): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me')
            ->withHeader('Authorization', 'Bearer fixture.only.signature');
        $action = new CurrentPrincipalAction(
            $this->principal($this->snapshot()),
            new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()))
        );

        $response = $action->handle($request);

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([
            'status' => 'success',
            'data'   => [
                'user_id'     => self::USER,
                'email'       => 'synthetic@example.test',
                'roles'       => ['ROLE_SUPER_ADMIN'],
                'permissions' => []
            ]
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Refuses no bearer credential without asking the decoder to interpret it
     */
    public function testMissingBearerDoesNotReachThePrincipalReader(): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me');
        $decoder = $this->createMock(TokenDecoder::class);
        $decoder->expects($this->never())->method('decode');
        $action = new CurrentPrincipalAction(
            $this->principal([], $decoder),
            new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()))
        );
        $this->expectException(AuthenticationRequired::class);

        $action->handle($request);
    }

    /**
     * Does not trust a decoded access claim if the live User or session no longer agrees
     */
    #[DataProvider('staleAuthority')]
    public function testChangesToPersistedAuthorityRefuseThePrincipal(string $id, string $column, mixed $value): void
    {
        $snapshot = $this->snapshot();
        $snapshot[$id][$column] = $value;
        $this->expectException(AuthenticationRequired::class);

        $this->principal($snapshot)->read('fixture.only.signature');
    }

    /**
     * Supplies current authority states that disagree with the presented session
     *
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function staleAuthority(): iterable
    {
        yield 'disabled user' => [self::USER, 'state', 'disabled'];
        yield 'user reauthenticated' => [self::USER, 'authentication_version', 2];
        yield 'session version mismatch' => [self::SESSION, 'authentication_version', 2];
        yield 'revoked session' => [self::SESSION, 'revoked', 1];
        yield 'idle session expired' => [self::SESSION, 'idle_expires_at', self::NOW];
        yield 'session belongs to another user' => [self::SESSION, 'user_id', '1a000000-0000-4000-8000-000000000009'];
    }

    /**
     * Rejects claims with the wrong purpose, stale time or invalid identity even when the decoder returns them
     */
    #[DataProvider('invalidClaims')]
    public function testInvalidDecodedClaimsCannotSelectAPrincipal(array $override): void
    {
        $decoder = $this->createStub(TokenDecoder::class);
        $decoder->method('decode')->willReturn(array_replace([
            'type' => 'access', 'auth_version' => 1, 'sub' => self::USER, 'sid' => self::SESSION,
            'iat' => new DateTimeImmutable(self::CREATED), 'exp' => new DateTimeImmutable('2030-01-01T00:15:00Z')
        ], $override));
        $this->expectException(AuthenticationRequired::class);

        $this->principal($this->snapshot(), $decoder)->read('fixture.only.signature');
    }

    /**
     * Supplies decoded claims that cannot establish live access
     *
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidClaims(): iterable
    {
        yield 'wrong purpose' => [['type' => 'refresh']];
        yield 'expired at the boundary' => [['exp' => new DateTimeImmutable(self::NOW)]];
        yield 'invalid subject' => [['sub' => 'not a User ID']];
    }

    /**
     * Refuses to substitute implied administrator authority for a missing persisted assignment
     */
    public function testMissingRoleFailsClosed(): void
    {
        $snapshot = $this->snapshot();
        unset($snapshot[self::ROLE]);
        $this->expectException(UnexpectedValueException::class);

        $this->principal($snapshot)->read('fixture.only.signature');
    }

    /**
     * Rechecks live authority before using the trusted caller as the password target
     */
    #[DataProvider('passwordChangeAdmission')]
    public function testSelfChangeChecksCurrentSessionInsideTheWrite(string $state, int $status): void
    {
        $decoder = $this->createStub(TokenDecoder::class);
        $claims = [
            'type' => 'access', 'auth_version' => 1, 'sub' => self::USER, 'sid' => self::SESSION,
            'iat' => new DateTimeImmutable(self::CREATED), 'exp' => new DateTimeImmutable('2030-01-01T00:15:00Z')
        ];
        $decoder->method('decode')->willReturn($claims, $state === 'stale' ? [...$claims, 'auth_version' => 2] : $claims);
        $principal = $this->principal($this->snapshot(), $decoder);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')->with('DELETE FROM account_write_fence WHERE id = 0');
        $connection->method('transactional')->willReturnCallback(static fn (Closure $work): mixed => $work($connection));
        $users = $this->createMock(UserRepository::class);
        $hash = PasswordHash::fromString(password_hash('fixture-only', PASSWORD_BCRYPT, ['cost' => 4]));
        $at = new DateTimeImmutable(self::NOW);
        $account = User::invite(UserId::fromString(self::USER), EmailAddress::fromString('synthetic@example.test'), $at);
        $account->activate($hash, $at);
        $users->expects($state === 'stale' ? self::never() : self::once())->method('getById')
            ->with(self::equalTo($account->getId()))->willReturn($account);
        $users->expects($state === 'valid' ? self::once() : self::never())->method('replaceAuthenticationAuthority')->willReturn(true);
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($at);
        $validator = $this->createStub(PasswordValidator::class);
        $validator->method('validate')->willReturn($state === 'valid');
        $hasher = $this->createStub(PasswordHasher::class);
        $hasher->method('hash')->willReturn($hash->toString());
        $grants = $this->createStub(PasswordResetGrantRepository::class);
        $sessions = new SessionRevocationService($this->createStub(RefreshSessionRepository::class));
        $events = $this->createStub(EventDispatcher::class);
        $action = new ChangePasswordAction(
            $principal,
            static fn (Closure $admit): PasswordManagement => new PasswordManagement(
                $users, $grants, $sessions, new SqliteAccountUnitOfWork($connection, $admit),
                $clock, $hasher, $validator, $hash, $events
            ),
            new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()))
        );
        $request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/auth/password/change')
            ->withHeader('Authorization', 'Bearer fixture.only.signature')
            ->withAttribute(AccountInput::class, ['current_password' => 'synthetic fixture', 'password' => 'replacement fixture']);
        try {
            $response = $action->handle($request);
            self::assertSame($status, $response->getStatusCode());
            self::assertSame(['status' => 'success', 'data' => ['changed' => true]], json_decode(
                (string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR
            ));
            self::assertCount(2, $response->getHeader('Set-Cookie'));
        } catch (SafeHttpFailure $failure) {
            self::assertSame($status, $failure->status());
        }
    }

    /**
     * Supplies successful, stale, and wrong-password interactions
     *
     * @return iterable<array{string, int}>
     */
    public static function passwordChangeAdmission(): iterable
    {
        yield ['valid', 200];
        yield ['stale', 401];
        yield ['wrong current password', 400];
    }

    /**
     * Supplies decoded claims and rows at the public decoder and storage seams, without a database
     *
     * @param array<string, array<string, mixed>> $snapshot
     */
    private function principal(array $snapshot, ?TokenDecoder $decoder = null): CurrentAccountPrincipal
    {
        if ($decoder === null) {
            $decoder = $this->createStub(TokenDecoder::class);
            $decoder->method('decode')->willReturn([
                'type' => 'access', 'auth_version' => 1, 'sub' => self::USER, 'sid' => self::SESSION,
                'iat'  => new DateTimeImmutable(self::CREATED), 'exp' => new DateTimeImmutable('2030-01-01T00:15:00Z')
            ]);
        }
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable(self::NOW));
        $connection = $this->createStub(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $read): mixed => $read());
        $connection->method('fetchAssociative')->willReturnCallback(
            static fn (string $query, array $parameters): array|false => $snapshot[$parameters[0]] ?? false
        );
        $sessions = new SqliteRefreshSessions($connection);
        $roles = new SqliteFirstAdminRole($connection);

        return new CurrentAccountPrincipal($decoder, $clock, $connection, new SqliteUsers($connection, $roles, $sessions), $sessions, $roles);
    }

    /**
     * Supplies an active managed administrator and a live refresh-family snapshot
     *
     * @return array<string, array<string, mixed>>
     */
    private function snapshot(): array
    {
        return [
            self::USER    => [
                'id' => self::USER, 'email' => 'synthetic@example.test', 'role_id' => self::ROLE,
                'state' => 'active', 'password_hash' => password_hash('synthetic fixture', PASSWORD_BCRYPT, ['cost' => 4]),
                'created_at' => self::CREATED, 'updated_at' => self::CREATED, 'authentication_version' => 1,
                'authentication_revision' => 1, 'assignment_revision' => 0, 'canonical_email_revision' => 0
            ],
            self::SESSION => [
                'id' => self::SESSION, 'user_id' => self::USER, 'digest' => str_repeat('c', 64), 'history' => '[]',
                'created_at' => self::CREATED, 'last_activity_at' => self::CREATED,
                'idle_expires_at' => '2030-01-02T00:00:00.000000Z', 'absolute_expires_at' => '2030-02-01T00:00:00.000000Z',
                'authentication_version' => 1, 'remembered' => 0, 'revision' => 0, 'revoked' => 0
            ],
            self::ROLE    => [
                'name' => 'ROLE_SUPER_ADMIN', 'revision' => '1a000000-0000-4000-8000-000000000004:1',
                'created_at' => self::CREATED, 'updated_at' => self::CREATED
            ]
        ];
    }
}
