<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\UserDirectory;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class PostgresUserDirectory
 */
final readonly class PostgresUserDirectory implements UserDirectory
{
    private const string DIRECTORY = 'SELECT member.id, member.canonical_email, member.state, member.created_at,
        member.updated_at, role.name AS role_name, CASE WHEN role.managed THEN 1 ELSE 0 END AS role_managed
        FROM account_user member JOIN account_role role ON role.id = member.role_id';

    /**
     * Constructs PostgresUserDirectory
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function find(UserId $userId): ?DirectoryUser
    {
        $row = $this->connection->fetchAssociative(
            self::DIRECTORY.' WHERE member.id = ?',
            [$userId->toString()]
        );

        return $row === false ? null : self::view($row);
    }

    /**
     * @inheritDoc
     */
    public function page(Pagination $pagination): ResultSet
    {
        $sort = array_key_first($pagination->orderings()) ?? 'Created';
        $column = match ($sort) {
            'ID' => 'id COLLATE "C"',
            'Created' => 'created_at COLLATE "C"',
            default => throw new LogicException('Unsupported User directory sort.')
        };
        $direction = ($pagination->orderings()[$sort] ?? Pagination::ASC) === Pagination::DESC ? 'DESC' : 'ASC';
        $order = "$column $direction, id COLLATE \"C\" ASC";
        $rows = $this->connection->fetchAllAssociative(
            'WITH directory AS NOT MATERIALIZED ('.self::DIRECTORY.")
			 SELECT totals.total, page.* FROM (SELECT COUNT(*) AS total FROM directory) totals
			 LEFT JOIN (SELECT * FROM directory ORDER BY $order LIMIT ? OFFSET ?) page ON TRUE ORDER BY $order",
            [$pagination->limit(), $pagination->offset()]
        );
        /** @var ArrayList<DirectoryUser> $records */
        $records = ArrayList::of(DirectoryUser::class);
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $records->add(self::view($row));
            }
        }

        $total = new AccountRow($rows[0])->number('total');

        return ResultSet::strict($pagination->page(), $pagination->perPage(), $total, $records);
    }

    /**
     * Projects the safely selected values into a typed view
     *
     * @param array<string, mixed> $record
     */
    private static function view(array $record): DirectoryUser
    {
        $row = new AccountRow($record);

        return new DirectoryUser(
            UserId::fromString($row->text('id')),
            $row->text('canonical_email'),
            UserState::from($row->text('state')),
            RoleName::fromString($row->text('role_name')),
            $row->number('role_managed') === 1,
            $row->time('created_at'),
            $row->time('updated_at')
        );
    }
}
