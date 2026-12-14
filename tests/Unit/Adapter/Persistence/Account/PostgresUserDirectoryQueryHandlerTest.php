<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresUserDirectoryQueryHandler;
use App\Application\Account\DirectoryUser;
use App\Application\Account\GetDirectoryUser;
use App\Application\Account\ListDirectoryUsers;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresUserDirectoryQueryHandlerTest
 */
final class PostgresUserDirectoryQueryHandlerTest extends TestCase
{
    private const string USER = '07000000-0000-4000-8000-000000000001';
    private const array ROW = [
        'id'              => self::USER,
        'canonical_email' => 'directory@example.test',
        'state'           => 'disabled',
        'created_at'      => '2025-06-07T08:09:10.123456Z',
        'updated_at'      => '2025-06-07T08:09:11.567890Z',
        'role_name'       => 'ROLE_READER',
        'role_managed'    => 0
    ];

    /**
     * Keeps the total and safe rows associated with the requested page
     */
    public function testPageProjectsTheReturnedUsersAndKeepsTheFullTotal(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([self::ROW + ['total' => 3]]);
        $directory = new PostgresUserDirectoryQueryHandler($connection);
        $queryType = $directory::queryRegistration();
        $query = $queryType::fromArray(['page' => 2, 'per_page' => 1, 'orderings' => ['ID' => 'DESC']]);
        $page = $directory->handle(QueryMessage::create($query));

        self::assertInstanceOf(ResultSet::class, $page);
        self::assertSame([2, 1, 3, 3], [$page->page(), $page->perPage(), $page->totalPages(), $page->totalRecords()]);
        $user = $page->records()->toArray()[0];
        self::assertSame(self::USER, $user->userId->toString());
        self::assertSame(UserState::DISABLED, $user->state);
        self::assertSame('ROLE_READER', $user->roleName->toString());
        self::assertFalse($user->managedRole);
    }

    /**
     * Retains the total when the requested page has no rows
     */
    public function testEmptyPageIsNotAUserWithNullFields(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['id' => null, 'total' => 3]]);
        $query = new ListDirectoryUsers(Pagination::strict(5, 1));
        $page = new PostgresUserDirectoryQueryHandler($connection)->handle(QueryMessage::create($query));

        self::assertInstanceOf(ResultSet::class, $page);
        self::assertSame([5, 3, []], [$page->page(), $page->totalRecords(), $page->records()->toArray()]);
    }

    /**
     * Preserves the safe detail display values and their precision
     */
    public function testDetailProjectsTheExactRoleAndDates(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(self::ROW);
        $query = new GetDirectoryUser(UserId::fromString(self::USER));
        $answer = new PostgresUserDirectoryQueryHandler($connection)->handle(QueryMessage::create($query));

        self::assertInstanceOf(DirectoryUser::class, $answer);
        self::assertSame('directory@example.test', $answer->canonicalEmail);
        self::assertSame('2025-06-07T08:09:10+00:00', $answer->createdAt->format(DATE_ATOM));
        self::assertSame('2025-06-07T08:09:11+00:00', $answer->updatedAt->format(DATE_ATOM));
    }

    /**
     * Reports an absent User as not found
     */
    public function testMissingDetailIsNotFound(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(false);
        $this->expectException(ResourceNotFound::class);
        $query = new GetDirectoryUser(UserId::fromString(self::USER));
        new PostgresUserDirectoryQueryHandler($connection)->handle(QueryMessage::create($query));
    }

    /**
     * Rejects ordering from outside the directory's allowlist before querying storage
     */
    public function testUnsupportedOrderingNeverReachesStorage(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $this->expectException(LogicException::class);
        $query = new ListDirectoryUsers(Pagination::strict(1, 1, ['Name' => 'ASC']));
        new PostgresUserDirectoryQueryHandler($connection)->handle(QueryMessage::create($query));
    }

    /**
     * Rejects unrelated queries before reading the directory
     */
    public function testUnsupportedQueryNeverReachesStorage(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAssociative');
        $this->expectException(LogicException::class);
        new PostgresUserDirectoryQueryHandler($connection)->handle(
            QueryMessage::create(new ListRoles(Pagination::strict()))
        );
    }
}
