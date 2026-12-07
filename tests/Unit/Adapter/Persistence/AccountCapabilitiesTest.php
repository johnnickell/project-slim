<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountClock;
use App\Adapter\Persistence\Account\RandomRefreshCredential;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use Doctrine\DBAL\Connection;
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
     * Reports connection closure without opening or querying the database
     */
    public function testClosureReflectsConnectionState(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isConnected')->willReturn(true, false);
        $unit = new SqliteAccountUnitOfWork($connection);

        self::assertFalse($unit->isClosed());
        self::assertTrue($unit->isClosed());
    }
}
