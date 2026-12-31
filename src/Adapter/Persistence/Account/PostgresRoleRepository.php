<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class PostgresRoleRepository
 *
 * Persists complete Role snapshots within the account writer fence.
 */
final readonly class PostgresRoleRepository implements RoleRepository
{
    /**
     * Constructs PostgresRoleRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function add(Role $role): void
    {
        $this->requireTransaction();
        if (!$role->getRevision()->isInitial() || $role->getPermissionIds() !== []) {
            throw new LogicException('A new Role must have its initial revision and no permissions.');
        }

        $id = $role->getId()->toString();
        if ($this->connection->fetchOne('SELECT 1 FROM account_retired_role WHERE id = ?', [$id]) !== false) {
            throw new StateConflict();
        }

        try {
            $this->connection->insert('account_role', [
                'id'         => $id,
                'name'       => $role->getName()->toString(),
                'managed'    => $role->isManaged() ? 'true' : 'false',
                'revision'   => $role->getRevision()->toString(),
                'created_at' => AccountRow::encodeTime($role->getCreatedAt()),
                'updated_at' => AccountRow::encodeTime($role->getUpdatedAt())
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new StateConflict();
        }
    }

    /**
     * @inheritDoc
     */
    public function getById(RoleId $id): ?Role
    {
        return $this->find('id', $id->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByName(RoleName $name): ?Role
    {
        return $this->find('name', $name->toString());
    }

    /**
     * @inheritDoc
     */
    public function validateCurrent(Role $expected): bool
    {
        $this->requireTransaction();
        $locked = $this->connection->fetchOne(
            'SELECT 1 FROM account_role WHERE id = ? FOR UPDATE',
            [$expected->getId()->toString()]
        );
        if ($locked === false) {
            return false;
        }

        $current = $this->getById($expected->getId());

        return $current !== null && $current->hasSameState($expected);
    }

    /**
     * @inheritDoc
     */
    public function replace(Role $expected, Role $replacement): bool
    {
        if (!$this->validateCurrent($expected)) {
            return false;
        }

        $expected->assertCustom();
        if ($expected->hasSameState($replacement)) {
            return true;
        }

        $previous = array_map(static fn (PermissionId $id): string => $id->toString(), $expected->getPermissionIds());
        $next = array_map(static fn (PermissionId $id): string => $id->toString(), $replacement->getPermissionIds());
        $added = array_diff($next, $previous);
        $removed = array_diff($previous, $next);
        $time = $replacement->getUpdatedAt();
        $candidate = match (true) {
            count($added) === 1 && $removed === [] => $expected->grantPermissionToCustom(
                PermissionId::fromString(reset($added)),
                $time
            ),
            count($removed) === 1 && $added === [] => $expected->revokePermissionFromCustom(
                PermissionId::fromString(reset($removed)),
                $time
            ),
            default => $expected->renameCustom($replacement->getName(), $time)
        };
        if (!$candidate->hasSameState($replacement)) {
            return false;
        }

        foreach ($next as $permissionId) {
            $authoritative = $this->connection->fetchOne(
                'SELECT 1 FROM account_permission WHERE id = ? AND tier = ? FOR SHARE',
                [$permissionId, PermissionTier::ADMIN_SAFE->value]
            );
            if ($authoritative === false) {
                return false;
            }
        }

        $id = $expected->getId()->toString();
        try {
            $changed = $this->connection->update('account_role', [
                'name'       => $replacement->getName()->toString(),
                'revision'   => $replacement->getRevision()->toString(),
                'updated_at' => AccountRow::encodeTime($time)
            ], ['id' => $id]);
        } catch (UniqueConstraintViolationException) {
            throw new StateConflict();
        }
        if ($changed !== 1) {
            return false;
        }

        foreach ($added as $permissionId) {
            $this->connection->insert('account_role_permission', ['role_id' => $id, 'permission_id' => $permissionId]);
        }
        foreach ($removed as $permissionId) {
            $this->connection->delete('account_role_permission', ['role_id' => $id, 'permission_id' => $permissionId]);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function remove(Role $role): bool
    {
        if (!$this->validateCurrent($role)) {
            return false;
        }

        $role->assertCustom();
        $id = $role->getId()->toString();
        $assigned = $this->connection->fetchOne(
            'SELECT 1 FROM account_user WHERE ? IN (role_id, additional_role_id) LIMIT 1',
            [$id]
        );
        if ($assigned !== false) {
            return false;
        }

        // The package owns the outer transaction. Keep removal and its identity reservation atomic.
        $this->connection->delete('account_role_permission', ['role_id' => $id]);
        $this->connection->delete('account_role', ['id' => $id]);
        $this->connection->insert('account_retired_role', ['id' => $id]);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function getContainingPermission(PermissionId $id): array
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function validatePermissionReference(PermissionId $permissionId): bool
    {
        $this->requireTransaction();

        return $this->connection->fetchOne(
            'SELECT 1 FROM account_permission WHERE id = ? FOR SHARE',
            [$permissionId->toString()]
        ) !== false;
    }

    /**
     * @inheritDoc
     */
    public function validateCustomPermissionGrant(Permission $expected): bool
    {
        $this->requireTransaction();
        if ($expected->getTier() !== PermissionTier::ADMIN_SAFE) {
            return false;
        }

        return $this->connection->fetchOne(
            'SELECT 1 FROM account_permission WHERE id = ? AND name = ? AND tier = ? AND managed = ?
             AND created_at = ? FOR SHARE',
            [
                $expected->getId()->toString(),
                $expected->getName()->toString(),
                PermissionTier::ADMIN_SAFE->value,
                $expected->isManaged() ? 'true' : 'false',
                AccountRow::encodeTime($expected->getCreatedAt())
            ]
        ) !== false;
    }

    /**
     * Returns the failure for a package operation not registered in this slice
     */
    private static function outsideScope(): LogicException
    {
        return new LogicException('The requested Role repository operation is not registered.');
    }

    /**
     * Reads the complete Role from one statement snapshot, including empty membership
     *
     * @param 'id'|'name' $column
     */
    private function find(string $column, string $value): ?Role
    {
        $records = $this->connection->fetchAllAssociative(
            "SELECT role.*, CASE WHEN managed THEN 1 ELSE 0 END AS is_managed, member.permission_id
             FROM account_role role LEFT JOIN account_role_permission member ON member.role_id = role.id
             WHERE role.$column = ? ORDER BY member.permission_id",
            [$value]
        );
        if ($records === []) {
            return null;
        }

        $row = new AccountRow($records[0]);
        $permissions = [];
        foreach ($records as $record) {
            $permission = new AccountRow($record)->nullableText('permission_id');
            if ($permission !== null) {
                $permissions[] = PermissionId::fromString($permission);
            }
        }

        return Role::reconstitute(
            RoleId::fromString($row->text('id')),
            RoleName::fromString($row->text('name')),
            $permissions,
            $row->number('is_managed') === 1,
            $row->time('created_at'),
            $row->time('updated_at'),
            RoleRevision::fromString($row->text('revision'))
        );
    }

    /**
     * Requires the enclosing account writer transaction
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Role mutation requires the account writer transaction.');
        }
    }
}
