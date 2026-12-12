<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresRoleWriteTransaction;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class PostgresRoleWriteTransactionTest
 */
final class PostgresRoleWriteTransactionTest extends TestCase
{
    /**
     * Refuses a package write without admitted request scope
     */
    public function testRefusesUnadmittedCommand(): void
    {
        $connection = $this->createStub(Connection::class);
        $transaction = new PostgresRoleWriteTransaction($connection);

        $this->expectException(AuthenticationRequired::class);
        $transaction->commitTransactional(static fn () => self::fail('Unauthenticated write ran.'));
    }

    /**
     * Refuses to take ownership of an unrelated transaction
     */
    public function testRefusesAnUnrelatedTransaction(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $transaction = new PostgresRoleWriteTransaction($connection);

        $this->expectException(LogicException::class);
        $transaction->withAdmission(
            static fn () => self::fail('Admission ran inside another transaction.'),
            self::fail(...),
            self::fail(...)
        );
    }

    /**
     * Closes every prepared scope once, including rejection and transaction failure
     */
    #[DataProvider('outcomes')]
    public function testClosesTheAdmittedTransaction(string $stage): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturnOnConsecutiveCalls(
            false,
            true,
            $stage !== 'success'
        );
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects($stage === 'success' ? self::once() : self::never())->method('commit');
        $connection->expects($stage === 'success' ? self::never() : self::once())->method('rollBack');
        $transaction = new PostgresRoleWriteTransaction($connection);
        $authorize = static function () use ($stage): void {
            if ($stage === 'denied') {
                throw new PermissionDenied();
            }
        };
        $handle = static function () use ($transaction, $stage): string {
            if ($stage === 'invalid') {
                throw new LogicException();
            }

            $transaction->fence();

            return $transaction->commitTransactional(
                static fn (): string => $stage === 'failed write' ? throw new RuntimeException() : 'committed'
            );
        };

        if ($stage !== 'success') {
            $this->expectException(match ($stage) {
                'denied' => PermissionDenied::class,
                'invalid' => LogicException::class,
                default => RuntimeException::class
            });
        }
        self::assertSame('committed', $transaction->withAdmission($authorize, static fn () => null, $handle));
    }

    /**
     * Provides successful and unsuccessful admission and operation outcomes
     *
     * @return iterable<array{string}>
     */
    public static function outcomes(): iterable
    {
        yield ['success'];
        yield ['denied'];
        yield ['invalid'];
        yield ['failed write'];
    }

    /**
     * Reports a disconnected database as closed
     */
    public function testReportsClosedConnection(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isConnected')->willReturn(false);

        self::assertTrue(new PostgresRoleWriteTransaction($connection)->isClosed());
    }
}
