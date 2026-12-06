<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountDatabase;
use Closure;
use Doctrine\DBAL\Connection;
use org\bovigo\vfs\vfsStream;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * Class AccountDatabaseTest
 */
final class AccountDatabaseTest extends TestCase
{
    /**
     * Refuses to create an empty database while opening or reading a missing migration
     */
    public function testMissingStorageDoesNotOpenADriver(): void
    {
        $root = vfsStream::setup('account');
        $database = new AccountDatabase($root->url().'/missing.sqlite', self::unexpectedConnection(...));
        $this->expectExceptionMessage('Account storage has not been prepared.');

        $database->open();
    }

    /**
     * Refuses preparation before opening a driver if the migration cannot be read
     */
    public function testMissingMigrationDoesNotOpenADriver(): void
    {
        $root = vfsStream::setup('account');
        $database = new AccountDatabase($root->url().'/account.sqlite', self::unexpectedConnection(...));
        $this->expectExceptionMessage('Account migration could not be read.');

        $database->prepare($root->url().'/missing.sql');
    }

    /**
     * Opens only a matching schema and closes a connection rejected for mismatch
     */
    #[DataProvider('openVersions')]
    public function testOpeningRequiresTheExactSchema(int $version, bool $expected): void
    {
        $root = vfsStream::setup('account', 0700, ['account.sqlite' => 'virtual placeholder']);
        $path = $root->url().'/account.sqlite';
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')->with('PRAGMA user_version')->willReturn($version);
        $connection->expects($expected ? self::never() : self::once())->method('close');
        $database = new AccountDatabase($path, static function (array $options) use ($path, $connection): Connection {
            self::assertSame(['driver' => 'pdo_sqlite', 'path' => $path], $options);

            return $connection;
        });
        if (!$expected) {
            $this->expectExceptionMessage('Account storage schema does not match this checkout.');
        }

        self::assertSame($connection, $database->open());
    }

    /**
     * Supplies prepared and out-of-date versions
     *
     * @return iterable<string, array{int, bool}>
     */
    public static function openVersions(): iterable
    {
        yield 'expected version' => [1, true];
        yield 'unexpected version' => [2, false];
    }

    /**
     * Marks a version only after the whole migration succeeds inside the writer fence
     */
    #[DataProvider('migrationOutcomes')]
    public function testMigrationOnlyMarksSuccessfulFirstPreparation(int $version, string $driver, ?string $error): void
    {
        $sql = 'CREATE TABLE first (id INT); CREATE TABLE second (id INT);';
        $root = vfsStream::setup('account', 0700, ['migration.sql' => $sql]);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('transactional')
            ->willReturnCallback(static fn (Closure $work): mixed => $work($connection));
        $connection->method('fetchOne')->with('PRAGMA user_version')->willReturn($version);
        $connection->expects(self::once())->method('close');
        if ($version === 0) {
            // A PHPUnit double (no PDO constructor or connection); only the native exec result is modeled here.
            $native = $driver === 'wrong type' ? new stdClass() : $this->createMock(PDO::class);
            if ($native instanceof PDO) {
                $native->expects(self::once())->method('exec')->with($sql)->willReturn($driver !== 'refuses' ? 0 : false);
            }

            $connection->expects(self::once())->method('getNativeConnection')->willReturn($native);
        } else {
            $connection->expects(self::never())->method('getNativeConnection');
        }

        $statements = [];
        $connection->method('executeStatement')->willReturnCallback(static function (string $statement) use (&$statements): int {
            $statements[] = $statement;

            return 0;
        });
        $database = new AccountDatabase($root->url().'/account.sqlite', static fn (): Connection => $connection);
        try {
            $database->prepare($root->url().'/migration.sql');
            self::assertNull($error);
        } catch (RuntimeException $failure) {
            self::assertSame($error, $failure->getMessage());
        }

        self::assertSame([
            'PRAGMA busy_timeout = 5000',
            'PRAGMA foreign_keys = ON',
            'CREATE TABLE IF NOT EXISTS account_write_fence (id INTEGER PRIMARY KEY)',
            ...($driver === 'succeeds' ? ['PRAGMA user_version = 1'] : [])
        ], $statements);
    }

    /**
     * Supplies first setup, repeat setup and refusal outcomes
     *
     * @return iterable<string, array{int, string, string|null}>
     */
    public static function migrationOutcomes(): iterable
    {
        yield 'first setup' => [0, 'succeeds', null];
        yield 'already prepared' => [1, 'unused', null];
        yield 'unexpected version' => [2, 'unused', 'Account storage schema does not match this checkout.'];
        yield 'native execution refused' => [0, 'refuses', 'Account migration failed.'];
        yield 'wrong native connection' => [0, 'wrong type', 'Account migration failed.'];
    }

    /**
     * Fails immediately rather than allowing an unexpected native operation
     */
    private static function unexpectedConnection(): never
    {
        self::fail('No database connection should be attempted.');
    }
}
