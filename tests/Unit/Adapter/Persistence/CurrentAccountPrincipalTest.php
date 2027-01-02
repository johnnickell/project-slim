<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\ActionAccess;
use App\Adapter\Http\Api\V1\Auth\ChangePasswordAction;
use App\Adapter\Http\Api\V1\Me\CurrentPrincipalAction;
use App\Adapter\Http\Api\V1\Me\ListOwnedSessionsAction;
use App\Adapter\Http\Api\V1\Me\RevokeOwnedSessionAction;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use App\Adapter\Http\Responder\Api\V1\Me\OwnedSessionsResponder;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Application\Account\AccountPrincipal;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Command\RevokeSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\ListActiveSessions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\SessionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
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
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Factory\AppFactory;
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
        $connection->method('executeStatement')->willReturn(0);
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
                $users, $grants, $sessions, new PostgresAccountUnitOfWork($connection, $admit),
                $clock, $hasher, $validator, $hash, $events
            ),
            new AuthResponder($this->responder(), $this->responseFactory())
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
     * Maps a bounded page to the sole live actor and produces only the contracted public projection
     */
    public function testSessionPageUsesLiveOwnerAndCurrentSession(): void
    {
        $query = $this->createMock(QueryBus::class);
        $query->expects(self::once())->method('fetch')->willReturnCallback(static function (ListActiveSessions $request): ResultSet {
            self::assertSame(self::USER, $request->getActorId()->toString());
            self::assertSame(self::USER, $request->getUserId()->toString());
            self::assertSame(self::SESSION, $request->getCurrentSessionId()->toString());
            self::assertSame(1, $request->getPagination()->page());
            self::assertSame(2, $request->getPagination()->perPage());
            $records = ArrayList::of(SessionView::class);
            $created = new DateTimeImmutable('2030-01-01T02:00:00.123456+02:00');
            $records->add(new SessionView(
                RefreshSessionId::fromString(self::SESSION), UserId::fromString(self::USER), $created, $created,
                $created->modify('+1 hour'), $created->modify('+1 day'), true, true
            ));

            return ResultSet::strict(1, 2, 1, $records);
        });
        $action = new ListOwnedSessionsAction($query, $this->ownedSessionsResponder());
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me/sessions?per_page=2')
            ->withAttribute(AccountPrincipal::class, $this->admittedPrincipal());

        $response = $action->handle($request);

        self::assertSame([
            'page'          => 1,
            'per_page'      => 2,
            'total_pages'   => 1,
            'total_records' => 1,
            'records'       => [[
                'session_id'          => self::SESSION,
                'browser_family'      => 'Unknown',
                'device_class'        => 'unknown',
                'created_at'          => '2030-01-01T00:00:00+00:00',
                'last_activity_at'    => '2030-01-01T00:00:00+00:00',
                'idle_expires_at'     => '2030-01-01T01:00:00+00:00',
                'absolute_expires_at' => '2030-01-02T00:00:00+00:00',
                'remembered'          => true,
                'current'             => true
            ]]
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['data']);
    }

    /**
     * Rejects untrusted paging and a missing admitted principal before query dispatch
     */
    #[DataProvider('deniedSessionReads')]
    public function testRejectedSessionReadNeverQueries(string $queryString, string $failure): void
    {
        $query = $this->createMock(QueryBus::class);
        $query->expects(self::never())->method('fetch');
        $action = new ListOwnedSessionsAction($query, $this->ownedSessionsResponder());
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/me/sessions'.$queryString);
        if ($failure !== AuthenticationRequired::class) {
            $request = $request->withAttribute(AccountPrincipal::class, $this->admittedPrincipal());
        }
        $this->expectException($failure);

        $action->handle($request);
    }

    /** @return iterable<array{string, class-string<\Throwable>}> */
    public static function deniedSessionReads(): iterable
    {
        yield ['?page=1&page=2', SafeHttpFailure::class];
        yield ['?per_page=101', SafeHttpFailure::class];
        yield ['?owner=other', SafeHttpFailure::class];
        yield ['', AuthenticationRequired::class];
    }

    /**
     * Dispatches only the admitted actor and canonical target and maps safe write outcomes
     */
    #[DataProvider('sessionRevocationOutcomes')]
    public function testOwnedRevocationMapsTargetOutcome(?string $failure, int $status): void
    {
        $bus = $this->createMock(CommandBus::class);
        $bus->expects($status === 400 ? self::never() : self::once())->method('execute')->willReturnCallback(
            static function (RevokeSession $command) use ($failure): void {
                self::assertSame(self::USER, $command->getActorId()->toString());
                self::assertSame(self::SESSION, $command->getCurrentSessionId()->toString());
                self::assertSame(self::ROLE, $command->getTargetSessionId()->toString());
                if ($failure !== null) {
                    throw new $failure();
                }
            }
        );
        $action = new RevokeOwnedSessionAction($bus, $this->ownedSessionsResponder());
        $app = AppFactory::create();
        $app->delete('/me/sessions/{sessionId}', $action->handle(...));
        $request = new ServerRequestFactory()->createServerRequest('DELETE', '/me/sessions/'.($status === 400 ? 'bad' : self::ROLE))
            ->withAttribute(AccountPrincipal::class, $this->admittedPrincipal());

        try {
            $response = $app->handle($request);
            self::assertSame($status, $response->getStatusCode());
            self::assertSame($status === 200 ? ['status' => 'success', 'data' => null] : [
                'status' => 'fail', 'data' => ['intent' => 'use_logout']
            ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
        } catch (SafeHttpFailure $error) {
            self::assertSame($status, $error->status());
        } catch (StateConflict) {
            self::assertSame(409, $status);
        }

    }

    /** @return iterable<array{class-string<\Throwable>|null, int}> */
    public static function sessionRevocationOutcomes(): iterable
    {
        yield 'committed' => [null, 200];
        yield 'absent target' => [ResourceNotFound::class, 409];
        yield 'wrong owner' => [PermissionDenied::class, 409];
        yield 'current target' => [RuleViolation::class, 409];
        yield 'bad target' => [null, 400];
    }

    /**
     * Requires every declared grant from live persistence before handing off the request principal
     *
     * @param list<string> $grants
     */
    #[DataProvider('actionGrants')]
    public function testMatchedActionRequiresAllLiveGrants(array $grants, bool $allowed): void
    {
        $principal = $this->principal($this->snapshot(), permissions: static fn (): array => $grants);
        $app = AppFactory::create();
        $app->get('/me/sessions', ConjunctiveOwnSessionAction::class.':handle');
        $request = new ServerRequestFactory()->createServerRequest('GET', '/me/sessions')
            ->withHeader('Authorization', 'Bearer fixture.only.signature');
        $request = $app->addRoutingMiddleware()->performRouting($request);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($allowed ? self::once() : self::never())->method('handle')->willReturnCallback(
            static function (ServerRequestInterface $request): ResponseInterface {
                $principal = AccountActionSecurity::principal($request);
                self::assertSame(self::USER, $principal->userId()->toString());
                self::assertSame(self::SESSION, $principal->sessionId()->toString());

                return new ResponseFactory()->createResponse(200);
            }
        );
        if (!$allowed) {
            $this->expectException(PermissionDenied::class);
        }

        self::assertSame(200, new AccountActionSecurity($principal)->process($request, $handler)->getStatusCode());
    }

    /** @return iterable<array{list<string>, bool}> */
    public static function actionGrants(): iterable
    {
        yield [['READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS'], true];
        yield [['READ_OWN_SESSIONS'], false];
    }

    /**
     * Rejects missing, unknown or unusable Action access declarations
     */
    #[DataProvider('invalidActionAccess')]
    public function testInvalidActionAccessFailsClosed(string $callable): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid protected account Action access declaration.');

        ActionAccess::inspect($callable);
    }

    /** @return iterable<array{string}> */
    public static function invalidActionAccess(): iterable
    {
        yield 'wrong method' => [ConjunctiveOwnSessionAction::class.':other'];
        yield 'missing class' => ['NonexistentOwnSessionAction:handle'];
        yield 'missing attribute' => [CurrentPrincipalAction::class.':handle'];
        yield 'unknown grant' => [UnknownGrantOwnSessionAction::class.':handle'];
    }

    private function admittedPrincipal(): AccountPrincipal
    {
        return new AccountPrincipal(UserId::fromString(self::USER), RefreshSessionId::fromString(self::SESSION), [
            'user_id' => self::USER, 'email' => 'synthetic@example.test', 'roles' => [], 'permissions' => []
        ]);
    }

    /**
     * Builds the session presenter for an in-memory response
     */
    private function ownedSessionsResponder(): OwnedSessionsResponder
    {
        return new OwnedSessionsResponder($this->responder(), $this->responseFactory());
    }

    /**
     * Builds the shared response factory
     */
    private function responseFactory(): JSendResponseFactory
    {
        return new JSendResponseFactory(new ResponseFactory(), new StreamFactory());
    }

    /**
     * Creates a responder without a server or network
     */
    private function responder(): AccountResponder
    {
        return new AccountResponder($this->responseFactory());
    }

    /**
     * Supplies decoded claims and rows at the public decoder and storage seams, without a database
     *
     * @param array<string, array<string, mixed>> $snapshot
     */
    private function principal(array $snapshot, ?TokenDecoder $decoder = null, ?Closure $permissions = null): CurrentAccountPrincipal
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
        $connection->method('fetchFirstColumn')->willReturnCallback($permissions ?? static fn (): array => []);
        $connection->method('fetchAssociative')->willReturnCallback(
            static fn (string $query, array $parameters): array|false => $snapshot[$parameters[0]] ?? false
        );
        $sessions = new PostgresRefreshSessions($connection);
        $connection->method('fetchAllAssociative')->willReturnCallback(
            static function (string $query, array $parameters) use ($snapshot): array {
                $row = $snapshot[$parameters[0]] ?? null;

                return $row === null ? [] : [$row];
            }
        );
        $roles = new PostgresRoleRepository($connection);

        return new CurrentAccountPrincipal($decoder, $clock, $connection, new PostgresUsers($connection, $roles, $sessions), $sessions, $roles);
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
                'id'                       => self::USER,
                'email'                    => 'synthetic@example.test',
                'role_id'                  => self::ROLE,
                'additional_role_id'       => null,
                'state'                    => 'active',
                'password_hash'            => password_hash('synthetic fixture', PASSWORD_BCRYPT, ['cost' => 4]),
                'created_at'               => self::CREATED,
                'updated_at'               => self::CREATED,
                'authentication_version'   => 1,
                'authentication_revision'  => 1,
                'assignment_revision'      => 0,
                'canonical_email_revision' => 0
            ],
            self::SESSION => [
                'id' => self::SESSION, 'user_id' => self::USER, 'digest' => str_repeat('c', 64), 'history' => '[]',
                'created_at' => self::CREATED, 'last_activity_at' => self::CREATED,
                'idle_expires_at' => '2030-01-02T00:00:00.000000Z', 'absolute_expires_at' => '2030-02-01T00:00:00.000000Z',
                'authentication_version' => 1, 'remembered' => 0, 'revision' => 0, 'revoked' => 0
            ],
            self::ROLE    => [
                'id'            => self::ROLE,
                'permission_id' => null,
                'is_managed'    => 1,
                'name'          => 'ROLE_SUPER_ADMIN',
                'revision'      => '1a000000-0000-4000-8000-000000000004:1',
                'created_at'    => self::CREATED,
                'updated_at'    => self::CREATED
            ]
        ];
    }
}

#[RequiresPermission('READ_OWN_SESSIONS')]
#[RequiresPermission('DELETE_OWN_SESSIONS')]
final class ConjunctiveOwnSessionAction
{
    public function handle(): never
    {
        throw new LogicException('The inspector must not invoke the Action.');
    }
}

#[RequiresPermission('DELETE_SESSIONS')]
final class UnknownGrantOwnSessionAction
{
    public function handle(): never
    {
        throw new LogicException('An unknown declaration must not invoke the Action.');
    }
}
