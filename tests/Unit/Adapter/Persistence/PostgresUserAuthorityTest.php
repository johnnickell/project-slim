<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\StoredUser;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresUserAuthorityTest
 */
final class PostgresUserAuthorityTest extends TestCase
{
    private const string NOW = '2030-01-01T00:00:00.000000Z';
    private const string USER = '1a000000-0000-4000-8000-000000000001';
    private const string ROLE = '1a000000-0000-4000-8000-000000000002';
    private const string EMAIL = 'candidate@example.test';

    /**
     * Writes first-admin invitation state only with current assigned Role authority
     */
    #[DataProvider('roleStates')]
    public function testInvitationRequiresCurrentRole(bool $current): void
    {
        $user = $this->pending();
        $role = Role::defineManaged(
            RoleId::fromString(self::ROLE),
            RoleName::fromString(Role::SUPER_ADMIN_NAME),
            [],
            new DateTimeImmutable(self::NOW)
        );
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(false);
        $revision = $current ? $role->getRevision()->toString() : '1a000000-0000-4000-8000-000000000003:2';
        $connection->method('fetchAllAssociative')->willReturnCallback(
            static fn (string $sql, array $params): array => $params === [self::ROLE] ? [[
                'id'            => self::ROLE,
                'permission_id' => null,
                'is_managed'    => 1,
                'name'          => 'ROLE_SUPER_ADMIN',
                'created_at'    => self::NOW,
                'updated_at'    => self::NOW,
                'revision'      => $revision
            ]] : []
        );
        $connection->expects($current ? self::once() : self::never())->method('insert')->with(
            'account_user',
            self::callback(static fn (array $row): bool => $row['state'] === 'pending_activation'
                && $row['canonical_email'] === self::EMAIL && $row['role_id'] === self::ROLE
                && $row['password_hash'] === null && $row['authentication_revision'] === 0)
        );

        self::assertSame($current, $this->users($connection)->addWithRoleAssignments($user, [$role]));
    }

    /**
     * Supplies matching and stale Role revisions
     *
     * @return iterable<string, array{bool}>
     */
    public static function roleStates(): iterable
    {
        yield 'current managed role' => [true];
        yield 'stale managed role' => [false];
    }

    /**
     * Refuses to write when the canonical email is already held
     */
    public function testDuplicateCanonicalEmailCannotBeInserted(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('fetchAssociative')->with(
            self::stringContains('canonical_email = ?'),
            [self::EMAIL]
        )->willReturn($this->pendingRow());
        $connection->expects(self::never())->method('insert');
        $this->expectException(DuplicateEmailException::class);

        $this->users($connection)->add($this->pending());
    }

    /**
     * Couples a valid activation or login authority change to its new session
     */
    #[DataProvider('authorityChanges')]
    public function testAuthenticationReplacementCannotDetachSession(string $change, bool $accepted): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $when = $now->modify('+1 minute');
        $hash = PasswordHash::fromString(password_hash('synthetic fixture', PASSWORD_BCRYPT, ['cost' => 4]));
        $before = $this->pending();
        $row = $this->pendingRow();
        if ($change === 'login' || $change === 'disabled') {
            $before->activate($hash, $now);
            if ($change === 'disabled') {
                $before->disable($now);
            }
            $row = array_replace($row, [
                'state' => $before->getState()->value, 'password_hash' => $hash->toString(),
                'authentication_revision' => $before->getAuthenticationAuthorityRevision(),
                'authentication_version' => $before->getAuthenticationVersion()
            ]);
        }
        $after = clone $before;
        if ($change === 'login') {
            $after->recordSuccessfulLogin($when);
        } elseif ($change !== 'disabled') {
            $after->activate($hash, $when);
        }

        if ($change === 'stale') {
            $row['authentication_revision'] = 1;
        } elseif ($change === 'unchanged') {
            $after = $before;
        }
        if ($change === 'unrelated assignment') {
            $after->removeRole(RoleId::fromString(self::ROLE), $when);
            $after->assignRole(RoleId::generate(), $when);
        }
        $owner = $change === 'other user' ? UserId::generate() : $before->getId();
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $owner,
            RefreshCredential::fromString(str_repeat('a', 64)),
            $when,
            $when->modify('+30 minutes'),
            $when->modify('+8 hours'),
            $after->getAuthenticationVersion(),
            false
        );
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $write): mixed => $write());
        $connection->method('fetchAssociative')->willReturn($row);
        $connection->expects($accepted ? self::once() : self::never())->method('update')->with(
            'account_user',
            self::callback(static fn (array $record): bool => $record['state'] === 'active'
                && $record['authentication_revision'] === ($change === 'login' ? 2 : 1)),
            ['id' => self::USER]
        );
        $connection->expects($accepted ? self::once() : self::never())->method('insert')->with(
            'account_refresh_session',
            self::callback(static fn (array $record): bool => $record['user_id'] === self::USER
                && $record['authentication_version'] === $after->getAuthenticationVersion()
                && $record['revision'] === 0)
        );

        self::assertSame($accepted, $this->users($connection)->replaceAuthenticationAuthorityAndAddRefreshSession(
            $before,
            $after,
            $session
        ));
    }

    /**
     * Supplies supported authority transitions and fail-closed cases
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function authorityChanges(): iterable
    {
        yield 'activate and start session' => ['activate', true];
        yield 'login and start session' => ['login', true];
        yield 'changed persisted revision' => ['stale', false];
        yield 'disabled account' => ['disabled', false];
        yield 'unrelated session owner' => ['other user', false];
        yield 'activation cannot change Role assignments' => ['unrelated assignment', false];
        yield 'no activation password' => ['unchanged', false];
    }

    /**
     * Rejects authority mutation outside the account transaction
     */
    public function testNewUserRequiresTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);

        $this->users($connection)->add($this->pending());
    }

    /**
     * Checks current Role existence and assignment independently
     */
    public function testReferencesDoNotConfuseARoleWithAnAssignment(): void
    {
        $role = RoleId::fromString(self::ROLE);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::stringContains('additional_role_id'), [self::ROLE])->willReturn(false);
        $connection->method('fetchAllAssociative')->willReturnCallback(static fn (string $sql, array $params): array =>
            $params === [self::ROLE] ? [[
                'id'            => self::ROLE,
                'permission_id' => null,
                'is_managed'    => 1,
                'name'          => 'ROLE_SUPER_ADMIN',
                'created_at'    => self::NOW,
                'updated_at'    => self::NOW,
                'revision'      => '1a000000-0000-4000-8000-000000000003:1'
            ]] : []);
        $users = $this->users($connection);

        self::assertTrue($users->validateRoleAssignmentReference($role));
        self::assertFalse($users->hasRoleAssignment($role));
        self::assertFalse($users->validateRoleAssignmentReference(RoleId::generate()));
    }

    /**
     * Requires the expected Role before inserting an invitation with assignments
     */
    public function testInvitationRequiresExplicitExpectedRole(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::never())->method('fetchAssociative');
        $connection->expects(self::never())->method('insert');

        self::assertFalse($this->users($connection)->addWithRoleAssignments($this->pending(), []));
    }

    /**
     * Refuses to discard an unsupported third Role from a new User
     */
    public function testNewUserCannotDiscardThirdRole(): void
    {
        $user = $this->pending();
        $at = new DateTimeImmutable(self::NOW);
        $expected = [Role::defineManaged(
            RoleId::fromString(self::ROLE),
            RoleName::fromString(Role::SUPER_ADMIN_NAME),
            [],
            $at
        )];
        foreach (['ROLE_USER', 'ROLE_AUDITOR'] as $name) {
            $role = Role::define(RoleId::generate(), RoleName::fromString($name), [], $at);
            $user->assignRole($role->getId(), $at);
            $expected[] = $role;
        }
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $connection->expects(self::never())->method('insert');

        self::assertFalse($this->users($connection)->addWithRoleAssignments($user, $expected));
    }

    /**
     * Rejects a new User with no assignable Role
     */
    public function testNewUserRequiresManagedRole(): void
    {
        $user = User::invite(UserId::generate(), EmailAddress::fromString(self::EMAIL), new DateTimeImmutable(self::NOW));
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectExceptionMessage('First access requires a new pending User with the managed Role.');
        $this->expectException(LogicException::class);

        $this->users($connection)->add($user);
    }

    /**
     * Applies only the next password authority for the exact expected active account
     */
    #[DataProvider('passwordWriteOutcomes')]
    public function testPasswordAuthorityChangeComparesTheWholePredecessor(string $case): void
    {
        $hash = password_hash('synthetic fixture', PASSWORD_BCRYPT, ['cost' => 4]);
        $row = [...$this->pendingRow(), 'state' => 'active', 'password_hash' => $hash, 'authentication_revision' => 1];
        $current = StoredUser::hydrate($row);
        $next = clone $current;
        if ($case !== 'unchanged authority') {
            $next->changePassword(
                PasswordHash::fromString(password_hash('different fixture', PASSWORD_BCRYPT, ['cost' => 4])),
                new DateTimeImmutable(self::NOW)->modify('+1 second')
            );
        }

        $db = $this->createMock(Connection::class);
        $db->method('isTransactionActive')->willReturn(true);
        $db->method('fetchAssociative')->willReturnCallback(static function (string $query) use ($row, $case): array|false {
            if (!str_contains($query, 'FROM account_user')) {
                return false;
            }

            return $case === 'stale authority' ? [...$row, 'authentication_revision' => 2] : $row;
        });
        $db->method('transactional')->willReturnCallback(static fn (Closure $work): mixed => $work());
        $write = in_array($case, ['valid', 'write refused'], true);
        $db->expects($write ? self::once() : self::never())->method('update')->willReturnCallback(
            static function (string $table, array $data, array $key) use ($case): int {
                self::assertSame('account_user', $table);
                self::assertSame(['id' => self::USER], $key);
                self::assertSame(2, $data['authentication_version']);

                return $case === 'write refused' ? 0 : 1;
            }
        );
        self::assertSame($case === 'valid', $this->users($db)->replaceAuthenticationAuthority($current, $next));
    }

    /**
     * Supplies password write, stale authority and incomplete transition cases
     *
     * @return iterable<array{string}>
     */
    public static function passwordWriteOutcomes(): iterable
    {
        foreach (['valid', 'write refused', 'stale authority', 'unchanged authority'] as $case) {
            yield $case => [$case];
        }
    }

    /**
     * Keeps package administration outside this account storage contract
     */
    #[DataProvider('unsupportedOperations')]
    public function testUnsupportedOperationsFailBeforeStorage(Closure $operation): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAssociative');
        $connection->expects(self::never())->method('update');
        $this->expectExceptionMessage('This User repository is scoped to first access.');
        $this->expectException(LogicException::class);

        $operation($this->users($connection), $this->pending());
    }

    /**
     * Supplies unsupported package entry points
     *
     * @return iterable<string, array{Closure(PostgresUsers, User): mixed}>
     */
    public static function unsupportedOperations(): iterable
    {
        yield 'change role assignments' => [static fn (PostgresUsers $users, User $user) => $users->replaceRoleAssignments($user, $user)];
        yield 'reserve email change' => [static fn (PostgresUsers $users, User $user) => $users->replaceEmailChangeReservation($user, $user)];
        yield 'confirm email change' => [static fn (PostgresUsers $users, User $user) => $users->replaceEmailChangeConfirmation($user, $user)];
        yield 'correct invitation email' => [static fn (PostgresUsers $users, User $user) => $users->replacePendingInvitationEmail($user, $user)];
        yield 'replace registration' => [static fn (PostgresUsers $users, User $user) => $users->replacePendingRegistration($user, $user)];
        yield 'change lifecycle' => [static fn (PostgresUsers $users, User $user) => $users->replaceLifecycleState($user, $user)];
    }

    /**
     * Shares the DBAL seam with the managed Role and session adapters
     */
    private function users(Connection $connection): PostgresUsers
    {
        return new PostgresUsers(
            $connection,
            new PostgresRoleRepository($connection),
            new PostgresRefreshSessions($connection)
        );
    }

    /**
     * Supplies a pending User with the expected managed assignment
     */
    private function pending(): User
    {
        $now = new DateTimeImmutable(self::NOW);
        $user = User::invite(UserId::fromString(self::USER), EmailAddress::fromString(self::EMAIL), $now);
        $user->assignRole(RoleId::fromString(self::ROLE), $now);

        return $user;
    }

    /**
     * Supplies a not-yet-activated persisted User
     *
     * @return array<string, int|string|null>
     */
    private function pendingRow(): array
    {
        return [
            'id'                       => self::USER,
            'email'                    => self::EMAIL,
            'role_id'                  => self::ROLE,
            'additional_role_id'       => null,
            'state'                    => 'pending_activation',
            'password_hash'            => null,
            'created_at'               => self::NOW,
            'updated_at'               => self::NOW,
            'authentication_version'   => 1,
            'authentication_revision'  => 0,
            'assignment_revision'      => 1,
            'canonical_email_revision' => 0
        ];
    }
}
