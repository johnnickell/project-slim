<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresDirectorySnapshot;
use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use Closure;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresDirectorySnapshotTest
 */
final class PostgresDirectorySnapshotTest extends TestCase
{
    /**
     * Takes no database dependency for an unrelated message
     */
    public function testUnrelatedQueriesNeedNoConnection(): void
    {
        $filter = new PostgresDirectorySnapshot(static fn (): Connection => throw new LogicException());
        $message = QueryMessage::create(new GetUserById(UserId::generate()));
        $dispatched = null;
        $filter->process($message, static function (QueryMessage $queryMessage) use (&$dispatched): void {
            $dispatched = $queryMessage;
        });

        self::assertSame($message, $dispatched);
    }

    /**
     * Rejects a directory read rather than borrowing a potentially weaker outer snapshot
     */
    public function testDoesNotBorrowAnExistingTransaction(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $filter = new PostgresDirectorySnapshot(static fn (): Connection => $connection);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Directory reads require their own PostgreSQL snapshot.');
        $filter->process(QueryMessage::create(new GetDirectoryUser(UserId::generate())), static function (): void {
            self::fail('The directory query should not run.');
        });
    }

    /**
     * Requires a read-only repeatable snapshot before dispatch
     */
    public function testDispatchesInsideTheConfiguredSnapshot(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeStatement')
            ->with('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')->willReturn(0);
        $connection->expects(self::once())->method('transactional')->willReturnCallback(
            static fn (Closure $operation): mixed => $operation($connection)
        );
        $filter = new PostgresDirectorySnapshot(static fn (): Connection => $connection);
        $message = QueryMessage::create(new ListDirectoryUsers(Pagination::strict()));
        $dispatched = null;
        $filter->process($message, static function (QueryMessage $queryMessage) use (&$dispatched): void {
            $dispatched = $queryMessage;
        });

        self::assertSame($message, $dispatched);
    }
}
