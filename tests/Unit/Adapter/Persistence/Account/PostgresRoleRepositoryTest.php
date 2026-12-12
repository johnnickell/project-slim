<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresRoleRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresRoleRepositoryTest
 */
final class PostgresRoleRepositoryTest extends TestCase
{
    private const string TIME = '2030-01-01T00:00:00.000000Z';
    private const string ID = '09e382af-6057-4fb5-9016-fbddff21fc41';
    private const string PERMISSION = '09e382af-6057-4fb5-9016-fbddff21fc82';

    /**
     * Reads matching complete state without inventing a revision
     */
    public function testReadsCompleteRole(): void
    {
        $expected = self::role()->grantPermissionToCustom(PermissionId::fromString(self::PERMISSION), self::time());
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')->with(
            self::stringContains('WHERE role.name = ?'),
            ['ROLE_EXAMPLE']
        )->willReturn([self::row($expected, self::PERMISSION)]);

        $actual = new PostgresRoleRepository($connection)->getByName($expected->getName());

        self::assertTrue($actual?->hasSameState($expected));
    }

    /**
     * Distinguishes authoritative absence from a Role with empty membership
     */
    public function testReturnsNullForAbsentRole(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);

        self::assertNull(new PostgresRoleRepository($connection)->getById(RoleId::fromString(self::ID)));
    }

    /**
     * Inserts the authoritative initial state and rejects an already reserved identifier
     */
    #[DataProvider('creationStates')]
    public function testAddsOnlyANewRole(string $state): void
    {
        $role = self::role();
        $table = $this->createMock(Connection::class);
        $table->method('isTransactionActive')->willReturn($state !== 'unfenced');
        $table->method('fetchOne')->willReturn($state === 'retired' ? 1 : false);
        if ($state === 'insert' || $state === 'duplicate') {
            $insert = $table->expects(self::once())->method('insert')->with('account_role', [
                'id'         => self::ID,
                'name'       => 'ROLE_EXAMPLE',
                'managed'    => 'false',
                'revision'   => $role->getRevision()->toString(),
                'created_at' => self::TIME,
                'updated_at' => self::TIME
            ]);
            if ($state === 'duplicate') {
                $insert->willThrowException($this->createStub(UniqueConstraintViolationException::class));
                $this->expectException(StateConflict::class);
            }
        } else {
            $table->expects(self::never())->method('insert');
            $this->expectException($state === 'retired' ? StateConflict::class : LogicException::class);
        }

        if ($state === 'successor') {
            $role = $role->renameCustom(RoleName::fromString('ROLE_ELSE'), self::time());
        }
        new PostgresRoleRepository($table)->add($role);
    }

    /**
     * Provides successful and refused create states
     *
     * @return iterable<array{string}>
     */
    public static function creationStates(): iterable
    {
        yield ['insert'];
        yield ['retired'];
        yield ['duplicate'];
        yield ['successor'];
        yield ['unfenced'];
    }

    /**
     * Applies a matching rename without replacing membership or writing a no-op
     */
    #[DataProvider('renameStates')]
    public function testReplacesOnlyTheCurrentName(string $state): void
    {
        $role = self::role();
        $renamed = $role->renameCustom(RoleName::fromString('ROLE_ELSE'), self::time());
        $replacement = match ($state) {
            'same' => $role,
            'unsupported change' => $renamed->grantPermissionToCustom(
                PermissionId::fromString(self::PERMISSION),
                self::time()
            ),
            default => $renamed
        };
        $table = $this->createMock(Connection::class);
        $table->method('isTransactionActive')->willReturn(true);
        $table->method('fetchOne')->willReturn($state === 'absent' ? false : 1);
        $table->method('fetchAllAssociative')->willReturn([self::row($state === 'stale' ? $renamed : $role)]);
        if ($state === 'write' || $state === 'duplicate') {
            $update = $table->expects(self::once())->method('update')->with('account_role', [
                'name'       => 'ROLE_ELSE',
                'revision'   => $renamed->getRevision()->toString(),
                'updated_at' => self::TIME
            ], ['id' => self::ID]);
            if ($state === 'duplicate') {
                $update->willThrowException($this->createStub(UniqueConstraintViolationException::class));
                $this->expectException(StateConflict::class);
            } else {
                $update->willReturn(1);
            }
        } else {
            $table->expects(self::never())->method('update');
        }

        $replaced = new PostgresRoleRepository($table)->replace($role, $replacement);

        self::assertSame(in_array($state, ['same', 'write'], true), $replaced);
    }

    /**
     * Provides changed, unchanged, stale and ineligible replacements
     *
     * @return iterable<array{string}>
     */
    public static function renameStates(): iterable
    {
        yield ['same'];
        yield ['write'];
        yield ['stale'];
        yield ['absent'];
        yield ['duplicate'];
        yield ['unsupported change'];
    }

    /**
     * Writes one successor membership row with the corresponding revision or rejects the replacement
     */
    #[DataProvider('membershipStates')]
    public function testReplacesOneMembership(string $state): void
    {
        $role = self::role();
        $permission = PermissionId::fromString(self::PERMISSION);
        $granted = $role->grantPermissionToCustom($permission, self::time());
        $revoking = $state === 'revoke';
        $before = $revoking ? $granted : $role;
        $after = $revoking ? $granted->revokePermissionFromCustom($permission, self::time()) : $granted;
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('fetchOne')->willReturnCallback(static fn (string $sql): int|false =>
            str_contains($sql, 'account_permission') && $state === 'tier changed' ? false : 1);
        $database->method('fetchAllAssociative')->willReturn([
            self::row($before, $revoking ? self::PERMISSION : null)
        ]);
        $change = ['role_id' => self::ID, 'permission_id' => self::PERMISSION];
        $successful = in_array($state, ['grant', 'revoke'], true);
        $database->expects($state === 'tier changed' ? self::never() : self::once())->method('update')
            ->with('account_role', [
                'name' => 'ROLE_EXAMPLE', 'revision' => $after->getRevision()->toString(), 'updated_at' => self::TIME
            ], ['id' => self::ID])->willReturn($state === 'missing update' ? 0 : 1);
        $database->expects($state === 'grant' ? self::once() : self::never())->method('insert')
            ->with('account_role_permission', $change)->willReturn(1);
        $database->expects($revoking ? self::once() : self::never())->method('delete')
            ->with('account_role_permission', $change)->willReturn(1);

        self::assertSame($successful, new PostgresRoleRepository($database)->replace($before, $after));
    }

    /**
     * Lists the committed and refused membership replacements
     *
     * @return iterable<array{string}>
     */
    public static function membershipStates(): iterable
    {
        yield ['grant'];
        yield ['revoke'];
        yield ['tier changed'];
        yield ['missing update'];
    }

    /**
     * Locks the stored Permission and grant snapshot instead of trusting caller-supplied tier
     */
    public function testFencesAuthoritativePermission(): void
    {
        $id = PermissionId::fromString(self::PERMISSION);
        $name = PermissionName::fromString('READ_ROLES');
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $queries = [];
        $database->expects(self::exactly(2))->method('fetchOne')
            ->willReturnCallback(static function (string $sql, array $arguments) use (&$queries): int|false {
                $queries[] = $arguments;
                self::assertStringEndsWith(' FOR SHARE', $sql);

                return count($arguments) === 1 ? 1 : false;
            });
        $store = new PostgresRoleRepository($database);

        self::assertTrue($store->validatePermissionReference($id));
        self::assertFalse($store->validateCustomPermissionGrant(Permission::define($id, $name, self::time())));
        self::assertFalse($store->validateCustomPermissionGrant(
            Permission::defineManaged($id, $name, PermissionTier::SUPER_ADMIN_ONLY, self::time())
        ));
        self::assertSame([
            [self::PERMISSION], [self::PERMISSION, 'READ_ROLES', 'ADMIN_SAFE', 'false', self::TIME]
        ], $queries);
    }

    /**
     * Keeps assigned and stale Roles and permanently retires successfully removed identity
     */
    #[DataProvider('removalStates')]
    public function testRemovesOnlyCurrentUnassignedRoles(string $state): void
    {
        $role = self::role();
        $table = $this->createMock(Connection::class);
        $table->method('isTransactionActive')->willReturn(true);
        $table->method('fetchOne')->willReturnOnConsecutiveCalls(1, $state === 'assigned' ? 1 : false);
        $actual = $state === 'stale' ? $role->renameCustom(RoleName::fromString('ROLE_ELSE'), self::time()) : $role;
        $table->method('fetchAllAssociative')->willReturn([self::row($actual)]);
        $removed = [];
        if ($state === 'assigned' || $state === 'stale') {
            $table->expects(self::never())->method('delete');
            $table->expects(self::never())->method('insert');
        } else {
            $recordRemoval = static function (string $table, array $by) use (&$removed): int {
                $removed[$table] = $by;

                return 1;
            };
            $table->method('delete')->willReturnCallback($recordRemoval);
            $table->expects(self::once())->method('insert')->with('account_retired_role', ['id' => self::ID]);
        }

        self::assertSame($state === 'unassigned', new PostgresRoleRepository($table)->remove($role));
        if ($state === 'unassigned') {
            self::assertSame([
                'account_role_permission' => ['role_id' => self::ID],
                'account_role'            => ['id' => self::ID]
            ], $removed);
        }
    }

    /**
     * Provides states with and without live references and revision conflicts
     *
     * @return iterable<array{string}>
     */
    public static function removalStates(): iterable
    {
        yield ['assigned'];
        yield ['unassigned'];
        yield ['stale'];
    }

    /**
     * Refuses operations without a registered storage contract
     *
     * @phpstan-param list<mixed> $arguments
     */
    #[DataProvider('unregisteredOperations')]
    public function testUnregisteredOperationsFailClosed(string $method, array $arguments): void
    {
        $store = new PostgresRoleRepository($this->createStub(Connection::class));

        $this->expectException(LogicException::class);
        $store->$method(...$arguments);
    }

    /**
     * Provides the package methods not used by custom-Role writes
     *
     * @return iterable<array{string, list<mixed>}>
     */
    public static function unregisteredOperations(): iterable
    {
        $id = PermissionId::fromString(self::PERMISSION);
        yield ['getByIds', [[RoleId::fromString(self::ID)]]];
        yield ['getAll', [Pagination::strict()]];
        yield ['getManaged', []];
        yield ['getContainingPermission', [$id]];
    }

    /**
     * Returns the durable test time
     */
    private static function time(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::TIME);
    }

    /**
     * Creates a synthetic custom Role with empty membership
     */
    private static function role(): Role
    {
        return Role::define(RoleId::fromString(self::ID), RoleName::fromString('ROLE_EXAMPLE'), [], self::time());
    }

    /**
     * Creates the persisted fixture row
     *
     * @return array<string, mixed>
     */
    private static function row(Role $role, ?string $permission = null): array
    {
        return [
            'id'            => self::ID,
            'name'          => $role->getName()->toString(),
            'is_managed'    => 0,
            'revision'      => $role->getRevision()->toString(),
            'created_at'    => self::TIME,
            'updated_at'    => self::TIME,
            'permission_id' => $permission
        ];
    }
}
