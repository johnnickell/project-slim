<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountClock;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\RandomPasswordResetCredential;
use App\Adapter\Persistence\Account\RandomRefreshCredential;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountCapabilitiesTest
 */
final class AccountCapabilitiesTest extends TestCase
{
    /**
     * Returns a UTC instant for authority timestamps
     */
    public function testAccountTimeUsesUtc(): void
    {
        self::assertSame('UTC', new AccountClock()->now()->getTimezone()->getName());
    }

    /**
     * Generates a browser-compatible credential without contacting storage
     */
    public function testGeneratedRefreshAuthorityCanBeCarriedInTheCookie(): void
    {
        $credential = new RandomRefreshCredential()->generate();

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $credential->toString());
    }

    /**
     * Generates the expected opaque reset credential for one-time mail intake
     */
    public function testGeneratedResetCredentialsHaveTheExpectedEncoding(): void
    {
        $generator = new RandomPasswordResetCredential();
        $first = $generator->generate()->toString();
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first);
        self::assertTrue($generator->generate()->toString() !== $first, 'Reset credentials are independent');
    }

    /**
     * Keeps the PostgreSQL write fence when an explicit transaction owner is supplied
     */
    public function testExplicitTransactionOwnerKeepsTheWriterFence(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('transactional');
        $statements = [];
        $connection->method('executeStatement')->willReturnCallback(
            static function (string $sql) use (&$statements): int {
                $statements[] = $sql;

                return 0;
            }
        );
        $transaction = $this->createStub(TransactionalUnitOfWork::class);
        $transaction->method('commitTransactional')->willReturnCallback(static fn (callable $write): mixed => $write());
        $unit = new PostgresAccountUnitOfWork($connection, transaction: $transaction);

        $observed = $unit->commitTransactional(static function () use (&$statements): array {
            return $statements;
        });

        self::assertSame([
            'SET TRANSACTION ISOLATION LEVEL READ COMMITTED',
            "SET LOCAL lock_timeout = '5s'",
            'LOCK TABLE account_write_fence IN EXCLUSIVE MODE'
        ], $observed);
    }

    /**
     * Reports connection closure without opening or querying the database
     */
    public function testClosureReflectsConnectionState(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isConnected')->willReturn(true, false);
        $unit = new PostgresAccountUnitOfWork($connection);

        self::assertFalse($unit->isClosed());
        self::assertTrue($unit->isClosed());
    }
}
