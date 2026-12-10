<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\GetRoleMembership;
use App\Application\Account\RoleMembership;
use Closure;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class PostgresCatalogReads
 *
 * Answers the catalog queries using the released Views, without registering any write repository
 */
final readonly class PostgresCatalogReads implements QueryHandler
{
    /**
     * Constructs PostgresCatalogReads
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetRoleMembership::class;
    }

    /**
     * Handles the configured catalog queries without exposing stored entities
     *
     * @return ResultSet<RoleView>|ResultSet<PermissionView>|RoleView|PermissionView|RoleMembership
     */
    public function handle(QueryMessage $queryMessage): ResultSet|RoleView|PermissionView|RoleMembership
    {
        $query = $queryMessage->payload();

        return match (true) {
            $query instanceof ListRoles => $this->page(
                'account_role',
                'revision',
                $query->getPagination(),
                self::role(...)
            ),
            $query instanceof ListPermissions => $this->page(
                'account_permission',
                'tier',
                $query->getPagination(),
                self::permission(...)
            ),
            $query instanceof GetRoleById => self::role(
                $this->lookup('account_role', 'revision', $query->getRoleId()->toString())
            ),
            $query instanceof GetPermissionById => self::permission(
                $this->lookup('account_permission', 'tier', $query->getPermissionId()->toString())
            ),
            $query instanceof GetRoleMembership => $this->membership($query->roleId),
            default => throw new LogicException('Unsupported catalog query.')
        };
    }

    /**
     * Projects the Role identity without membership or persistence fields
     *
     * @param array<string, mixed> $record
     */
    private static function role(array $record): RoleView
    {
        $row = new AccountRow($record);

        return new RoleView(
            RoleId::fromString($row->text('id')),
            RoleName::fromString($row->text('name')),
            $row->number('managed') === 1,
            [],
            RoleRevision::fromString($row->text('revision'))
        );
    }

    /**
     * Projects a Permission definition into its safe package View
     *
     * @param array<string, mixed> $record
     */
    private static function permission(array $record): PermissionView
    {
        $row = new AccountRow($record);

        return new PermissionView(
            PermissionId::fromString($row->text('id')),
            PermissionName::fromString($row->text('name')),
            PermissionTier::from($row->text('tier')),
            $row->number('managed') === 1
        );
    }

    /**
     * Returns a page and its full dataset count from the same statement snapshot
     *
     * @template T of RoleView|PermissionView
     * @phpstan-param 'account_role'|'account_permission' $table
     * @phpstan-param 'revision'|'tier' $field
     * @phpstan-param Closure(array<string, mixed>): T $view
     * @phpstan-return ResultSet<T>
     */
    private function page(string $table, string $field, Pagination $pagination, Closure $view): ResultSet
    {
        $sort = array_key_first($pagination->orderings()) ?? 'Name';
        $column = match ($sort) {
            'Name' => 'name COLLATE "C"',
            'ID' => 'id COLLATE "C"',
            'Created' => 'created_at',
            default => throw new LogicException('Unsupported catalog sort.')
        };
        $direction = ($pagination->orderings()[$sort] ?? Pagination::ASC) === Pagination::DESC ? 'DESC' : 'ASC';
        $order = "$column $direction, id COLLATE \"C\" ASC";
        $rows = $this->connection->fetchAllAssociative(
            "SELECT totals.total, page.* FROM (SELECT COUNT(*) AS total FROM $table) totals
             LEFT JOIN (SELECT id, name, CASE WHEN managed THEN 1 ELSE 0 END AS managed, $field, created_at FROM $table
                        ORDER BY $order LIMIT ? OFFSET ?) page ON TRUE ORDER BY $order",
            [$pagination->limit(), $pagination->offset()]
        );
        /** @var ArrayList<T> $records */
        $records = ArrayList::of();
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $records->add($view($row));
            }
        }

        $total = new AccountRow($rows[0])->number('total');

        return ResultSet::strict($pagination->page(), $pagination->perPage(), $total, $records);
    }

    /**
     * Reads one exact identity; only authoritative absence is not found
     *
     * @phpstan-param 'account_role'|'account_permission' $table
     * @phpstan-param 'revision'|'tier' $field
     * @phpstan-return array<string, mixed>
     */
    private function lookup(string $table, string $field, string $id): array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT id, name, CASE WHEN managed THEN 1 ELSE 0 END AS managed, $field FROM $table WHERE id = ?",
            [$id]
        );

        return $row === false ? throw new ResourceNotFound() : $row;
    }

    /**
     * Reads the Role revision and membership in a single statement snapshot
     */
    private function membership(RoleId $id): RoleMembership
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT role.revision, permission.id, permission.name, permission.tier,
                    CASE WHEN permission.managed THEN 1 ELSE 0 END AS managed
             FROM account_role role
             LEFT JOIN account_role_permission member ON member.role_id = role.id
             LEFT JOIN account_permission permission ON permission.id = member.permission_id
             WHERE role.id = ? ORDER BY permission.id COLLATE "C"',
            [$id->toString()]
        );
        if ($rows === []) {
            throw new ResourceNotFound();
        }

        $permissions = [];
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $permissions[] = self::permission($row);
            }
        }

        $revision = RoleRevision::fromString(new AccountRow($rows[0])->text('revision'));

        return new RoleMembership($id, $revision, $permissions);
    }
}
