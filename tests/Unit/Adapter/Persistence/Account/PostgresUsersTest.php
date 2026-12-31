<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresUsersTest
 */
final class PostgresUsersTest extends TestCase
{
    private const string USER = '07000000-0000-4000-8000-000000000001';
    private const string ROLE = '07000000-0000-4000-8000-000000000002';
    private const string ADDITIONAL_ROLE = '07000000-0000-4000-8000-000000000003';

    /**
     * Returns typed Users while retaining the requested page and full total
     */
    public function testHydratesThePageWithTheFullTotal(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([[
            'id'                       => self::USER,
            'role_id'                  => self::ROLE,
            'additional_role_id'       => self::ADDITIONAL_ROLE,
            'email'                    => 'Directory@example.test',
            'state'                    => 'disabled',
            'created_at'               => '2025-06-07T08:09:10.123456Z',
            'updated_at'               => '2025-06-07T08:09:11.567890Z',
            'authentication_version'   => 1,
            'authentication_revision'  => 1,
            'assignment_revision'      => 1,
            'canonical_email_revision' => 1,
            'password_hash'            => null,
            'total'                    => 3
        ]]);
        $page = self::repository($connection)->getAll(Pagination::strict(2, 1, ['ID' => 'DESC']));

        self::assertSame([2, 1, 3], [$page->page(), $page->perPage(), $page->totalRecords()]);
        $user = $page->records()->toArray()[0];
        self::assertSame(self::USER, $user->getId()->toString());
        self::assertSame([self::ROLE, self::ADDITIONAL_ROLE], array_map(
            static fn (RoleId $roleId): string => $roleId->toString(),
            $user->getRoleIds()
        ));
        self::assertSame(UserState::DISABLED, $user->getState());
    }

    /**
     * Does not hydrate the empty-page total row as a User
     */
    public function testRetainsTheTotalOnAnEmptyPage(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['id' => null, 'total' => 3]]);
        $page = self::repository($connection)->getAll(Pagination::strict(5, 1));

        self::assertSame([5, 3, []], [$page->page(), $page->totalRecords(), $page->records()->toArray()]);
    }

    /**
     * Rejects ordering from outside the allowlist before querying storage
     */
    public function testUnsupportedOrderingNeverReachesStorage(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $this->expectException(LogicException::class);
        self::repository($connection)->getAll(Pagination::strict(1, 1, ['Name' => 'ASC']));
    }

    /**
     * Builds a repository without opening a database connection
     */
    private static function repository(Connection $connection): PostgresUsers
    {
        return new PostgresUsers(
            $connection,
            new PostgresRoleRepository($connection),
            new PostgresRefreshSessions($connection)
        );
    }
}
