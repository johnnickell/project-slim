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
     * Resolves the configured absolute target without probing the checkout database
     */
    public function testConfiguredTargetDoesNotFallBack(): void
    {
        $observed = [];
        AccountDatabase::configured(
            'sqlite:////var/fixture/selected.sqlite',
            '/var/fixture/private/',
            static function (string $path) use (&$observed): false {
                $observed[] = $path;

                return false;
            },
            static fn (): false => false
        );
        self::assertSame(['/var/fixture/selected.sqlite', '/var/fixture/private/admission.sqlite'], $observed);
    }

    /**
     * Rejects implicit, ambiguous and non-durable targets without inspecting a path
     */
    #[DataProvider('invalidUrls')]
    public function testInvalidTargetsAreRejected(string|false $url): void
    {
        $this->expectExceptionMessage('Set DATABASE_URL to an absolute on-disk SQLite URL.');
        AccountDatabase::configured($url, '/var/fixture/private', self::unexpectedConnection(...));
    }

    /**
     * Supplies configuration that cannot denote one supported account store
     *
     * @return iterable<string, array{string|false}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'unset' => [false];
        yield 'empty' => [''];
        yield 'memory' => ['sqlite:///:memory:'];
        yield 'temporary' => ['sqlite:///'];
        yield 'relative' => ['sqlite:///relative.sqlite'];
        yield 'alternate driver' => ['mysql://db.example.test/slim'];
        yield 'host' => ['sqlite://db.example.test//var/fixture/account.sqlite'];
        yield 'query' => ['sqlite:////var/fixture/account.sqlite?mode=memory'];
        yield 'fragment' => ['sqlite:////var/fixture/account.sqlite#other'];
        yield 'encoded' => ['sqlite:////var/fixture/account%2esqlite'];
        yield 'parent' => ['sqlite:////var/fixture/../account.sqlite'];
        yield 'duplicate separator' => ['sqlite:////var//fixture/account.sqlite'];
    }

    /**
     * Rejects aliases of the independently committed admission database and nonregular targets
     */
    #[DataProvider('unsafeTargets')]
    public function testStorageMustBeAnIndependentRegularFile(string $path, int $mode, string $message): void
    {
        $this->expectExceptionMessage($message);
        AccountDatabase::configured(
            'sqlite:///'.$path,
            '/private',
            static fn (): array => ['dev' => 1, 'ino' => 7, 'mode' => $mode],
            static fn (string $path): string => $path === '/alias' ? '/private' : $path
        );
    }

    /**
     * Supplies invalid resolved storage identities
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function unsafeTargets(): iterable
    {
        $separate = 'Account and admission storage must be separate.';
        yield 'selected admission path' => ['/private/admission.sqlite', 0100600, $separate];
        yield 'directory alias' => ['/alias/admission.sqlite', 0100600, $separate];
        yield 'hard link to admission' => ['/private/hard-link.sqlite', 0100600, $separate];
        yield 'nonregular target' => ['/private/symlink.sqlite', 0120777, 'Account storage must be a regular SQLite file.'];
    }

    /**
     * Refuses a nonregular admission entry without following it
     */
    #[DataProvider('nonregularAdmissionModes')]
    public function testNonregularAdmissionIsRejected(int $mode): void
    {
        $this->expectExceptionMessage('Admission storage must be a regular SQLite file.');
        AccountDatabase::configured(
            'sqlite:////private/selected.sqlite',
            '/private',
            static fn (string $path): array|false => $path === '/private/admission.sqlite'
                ? ['dev' => 1, 'ino' => 7, 'mode' => $mode] : false,
            static fn (string $path): string => $path
        );
    }

    /**
     * Supplies admission directory entries other than a regular file
     *
     * @return iterable<string, array{int}>
     */
    public static function nonregularAdmissionModes(): iterable
    {
        yield 'symbolic link' => [0120777];
        yield 'directory' => [0040700];
    }

    /**
     * Checks the preparation postcondition without opening SQLite
     */
    #[DataProvider('preparedIdentities')]
    public function testPreparationRequiresTwoDistinctExistingFiles(int $account, int $admission, ?string $error): void
    {
        if ($error !== null) {
            $this->expectExceptionMessage($error);
        }

        $database = AccountDatabase::configured(
            'sqlite:////private/selected.sqlite',
            '/private',
            static function (string $path) use ($account, $admission): array|false {
                $inode = $path === '/private/selected.sqlite' ? $account : $admission;

                return $inode === 0 ? false : ['dev' => 1, 'ino' => $inode, 'mode' => 0100600];
            },
            static fn (string $path): string => $path,
            requirePrepared: true
        );
        self::assertInstanceOf(AccountDatabase::class, $database);
    }

    /**
     * Supplies the possible identities of regular SQLite files after preparation
     *
     * @return iterable<string, array{int, int, ?string}>
     */
    public static function preparedIdentities(): iterable
    {
        $missing = 'Both SQLite files must exist after preparation.';
        yield 'account missing' => [0, 7, $missing];
        yield 'admission missing' => [7, 0, $missing];
        yield 'same file' => [7, 7, 'Account and admission storage must be separate.'];
        yield 'distinct files' => [7, 8, null];
    }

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
        yield 'expected version' => [3, true];
        yield 'unexpected version' => [1, false];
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
        if ($version < 3) {
            // A PHPUnit double (no PDO constructor or connection); only the native exec result is modeled here.
            $native = $driver === 'wrong type' ? new stdClass() : $this->createMock(PDO::class);
            if ($native instanceof PDO) {
                $migrations = array_slice([$sql, 'CREATE TABLE account_password_reset', 'CREATE TABLE account_owned_session_permission'], $version);
                $calls = $driver === 'succeeds' ? count($migrations) : 1;
                $native->expects(self::exactly($calls))->method('exec')->willReturnCallback(
                    static function (string $statement) use (&$migrations, $driver): int|false {
                        self::assertStringContainsString((string) array_shift($migrations), $statement);

                        return $driver === 'refuses' ? false : 0;
                    }
                );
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
            ...($driver === 'succeeds' ? ['PRAGMA user_version = 3'] : [])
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
        yield 'upgrade' => [1, 'succeeds', null];
        yield 'upgrade execution refused' => [1, 'refuses', 'Account migration failed.'];
        yield 'version two upgrade' => [2, 'succeeds', null];
        yield 'owned permissions execution refused' => [2, 'refuses', 'Account migration failed.'];
        yield 'already prepared' => [3, 'unused', null];
        yield 'unexpected version' => [4, 'unused', 'Account storage schema does not match this checkout.'];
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
