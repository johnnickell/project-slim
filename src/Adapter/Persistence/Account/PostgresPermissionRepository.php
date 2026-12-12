<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class PostgresPermissionRepository
 *
 * Resolves authoritative definitions for package membership commands, not definition writes.
 */
final readonly class PostgresPermissionRepository implements PermissionRepository
{
    /**
     * Constructs PostgresPermissionRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function getById(PermissionId $id): ?Permission
    {
        $record = $this->connection->fetchAssociative(
            "SELECT name, tier, CASE WHEN managed THEN 1 ELSE 0 END AS managed,
                    to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS created_at
             FROM account_permission WHERE id = ? FOR SHARE",
            [$id->toString()]
        );
        if ($record === false) {
            return null;
        }

        $row = new AccountRow($record);
        $name = PermissionName::fromString($row->text('name'));
        $tier = PermissionTier::from($row->text('tier'));
        $created = $row->time('created_at');
        if ($row->number('managed') === 1) {
            return Permission::defineManaged($id, $name, $tier, $created);
        }
        if ($tier !== PermissionTier::ADMIN_SAFE) {
            throw new LogicException('Invalid custom Permission tier.');
        }

        return Permission::define($id, $name, $created);
    }

    /**
     * @inheritDoc
     */
    public function add(Permission $permission): void
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function getByName(PermissionName $name): ?Permission
    {
        throw self::outsideScope();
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
    public function hasFeatureReference(PermissionId $id): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replace(Permission $expected, Permission $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function remove(Permission $permission): bool
    {
        throw self::outsideScope();
    }

    /**
     * Returns the failure for operations not registered with the account store
     */
    private static function outsideScope(): LogicException
    {
        return new LogicException('The requested Permission repository operation is not registered.');
    }
}
