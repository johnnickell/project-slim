<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\FirstAdminRole;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use LogicException;

/**
 * Class PostgresFirstAdminRole
 *
 * Persists the installation's managed administrator definition without exposing Role administration.
 */
final readonly class PostgresFirstAdminRole implements FirstAdminRole
{
    /**
     * Constructs PostgresFirstAdminRole
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Inserts the one managed Role inside first-admin setup
     */
    public function add(Role $role): void
    {
        if (
            !$this->connection->isTransactionActive()
            || !$role->isManaged()
            || $role->getName()->toString() !== Role::SUPER_ADMIN_NAME
            || $role->getPermissionIds() !== []
            || !$role->getRevision()->isInitial()
        ) {
            throw new LogicException('Invalid first-admin Role definition or transaction.');
        }

        $this->connection->insert('account_role', [
            'id'         => $role->getId()->toString(),
            'name'       => $role->getName()->toString(),
            'revision'   => $role->getRevision()->toString(),
            'created_at' => AccountRow::encodeTime($role->getCreatedAt()),
            'updated_at' => AccountRow::encodeTime($role->getUpdatedAt())
        ]);
    }

    /**
     * Reads the exact assigned Role with its persisted revision
     */
    public function getById(RoleId $id): ?Role
    {
        $record = $this->connection->fetchAssociative('SELECT * FROM account_role WHERE id = ?', [$id->toString()]);
        if ($record === false) {
            return null;
        }

        $row = new AccountRow($record);

        return Role::reconstitute(
            $id,
            RoleName::fromString($row->text('name')),
            [],
            true,
            $row->time('created_at'),
            $row->time('updated_at'),
            RoleRevision::fromString($row->text('revision'))
        );
    }
}
