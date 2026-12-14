<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountDatabase;
use Closure;
use Doctrine\DBAL\Connection;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AccountDatabaseTest extends TestCase
{
    #[DataProvider('invalidUrls')]
    public function testConfigurationRequiresAnExplicitPostgresTarget(string|false $url): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set DATABASE_URL to an explicit PostgreSQL URL with credentials and database.');

        AccountDatabase::configured($url);
    }

    /** @return iterable<string, array{string|false}> */
    public static function invalidUrls(): iterable
    {
        yield 'unset' => [false];
        yield 'empty' => [''];
        yield 'legacy' => ['sqlite:////var/account/legacy.sqlite'];
        yield 'other driver' => ['mysql://tester:fixture@host/db'];
        yield 'missing credentials' => ['postgresql://host/db'];
        yield 'missing database' => ['postgresql://tester:fixture@host/'];
        yield 'invalid port' => ['postgresql://tester:fixture@host:99999/db'];
        yield 'driver override' => ['postgresql://tester:fixture@host/db?driver=pdo_sqlite'];
        yield 'invalid percent sequence' => ['postgresql://tester:fix%ture@host/db'];
        yield 'NUL in credential' => ['postgresql://tester:fix%00ture@host/db'];
    }

    public function testValidConfigurationDoesNotContactTheServerUntilOpened(): void
    {
        self::assertInstanceOf(AccountDatabase::class, AccountDatabase::configured(
            'postgresql://fixture:fixture%2Bonly@db.invalid:5432/slim?sslmode=verify-full'
        ));
    }

    public function testOpeningChecksThatSetupCommitted(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->with('SELECT version FROM account_schema')->willReturn(5);

        self::assertSame($connection, new AccountDatabase(static fn (): Connection => $connection)->open());
    }

    #[DataProvider('unavailableStores')]
    public function testUnavailableDatabaseClosesAndDoesNotDiscloseDriverFailure(bool $wrongVersion): void
    {
        $connection = $this->createMock(Connection::class);
        $schema = $connection->method('fetchOne');
        if ($wrongVersion) {
            $schema->willReturn(1);
        } else {
            $schema->willThrowException(new RuntimeException('private driver detail'));
        }
        $connection->expects(self::once())->method('close');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PostgreSQL account storage is unavailable or not prepared');

        new AccountDatabase(static fn (): Connection => $connection)->open();
    }

    public function testSetupMarksTheSchemaReadyAfterImport(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::exactly(5))->method('exec')->with('fixture DDL')->willReturn(0);
        $connection = $this->createMock(Connection::class);
        $connection->method('getNativeConnection')->willReturn($pdo);
        $connection->method('fetchOne')->willReturn(null);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($connection));
        $imported = false;
        $connection->expects(self::once())->method('insert')->with('account_schema', ['version' => 1])
            ->willReturnCallback(static function () use (&$imported): int {
                self::assertTrue($imported);

                return 1;
            });

        new AccountDatabase(static fn (): Connection => $connection, static fn (): string => 'fixture DDL')
            ->prepare(static function () use (&$imported): void {
                $imported = true;
            });
    }

    #[DataProvider('schemaWriteFailures')]
    public function testSchemaErrorDoesNotPublishReadinessOrExposeTheDriverMessage(bool $driverThrows): void
    {
        $pdo = $this->createStub(PDO::class);
        $exec = $pdo->method('exec');
        if ($driverThrows) {
            $exec->willThrowException(new RuntimeException('private driver detail'));
        } else {
            $exec->willReturn(false);
        }
        $connection = $this->createMock(Connection::class);
        $connection->method('getNativeConnection')->willReturn($pdo);
        $connection->method('fetchOne')->willReturn(null);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($connection));
        $connection->expects(self::never())->method('insert');
        $connection->expects(self::once())->method('close');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/\APostgreSQL account setup failed\. For import, use an empty destination and check the SQLite snapshots\.\z/');

        new AccountDatabase(static fn (): Connection => $connection, static fn (): string => 'fixture DDL')->prepare();
    }

    /** @return iterable<string, array{bool}> */
    public static function schemaWriteFailures(): iterable
    {
        yield 'driver error' => [true];
        yield 'DDL refused' => [false];
    }

    public function testSetupRefusesToReuseAnUnsupportedSchema(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn('account_schema', 6);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($connection));
        $connection->expects(self::never())->method('getNativeConnection');
        $connection->expects(self::never())->method('insert');
        $connection->expects(self::once())->method('close');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PostgreSQL account setup failed.');

        new AccountDatabase(static fn (): Connection => $connection, static fn (): string => 'fixture DDL')->prepare();
    }

    /**
     * Applies only the migrations newer than the stored version
     *
     * @phpstan-param list<string> $expected
     */
    #[DataProvider('priorSchemas')]
    public function testSetupUpgradesAnExistingSchemaWithoutRecreatingIt(int $version, array $expected): void
    {
        $applied = [];
        $pdo = $this->createStub(PDO::class);
        $pdo->method('exec')->willReturnCallback(static function (string $sql) use (&$applied): int {
            $applied[] = $sql;

            return 0;
        });
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn('account_schema', $version);
        $connection->method('getNativeConnection')->willReturn($pdo);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($connection));
        $connection->expects(self::never())->method('insert');

        new AccountDatabase(static fn (): Connection => $connection, basename(...))->prepare();

        self::assertSame($expected, $applied);
    }

    /** @return iterable<int, array{int, list<string>}> */
    public static function priorSchemas(): iterable
    {
        $directory = 'postgresql-users-directory.sql';
        yield [1, ['postgresql-catalog.sql', 'postgresql-custom-roles.sql', 'postgresql-role-audit.sql', $directory]];
        yield [2, ['postgresql-custom-roles.sql', 'postgresql-role-audit.sql', $directory]];
        yield [3, ['postgresql-role-audit.sql', $directory]];
        yield [4, [$directory]];
    }

    public function testPreparedSchemaNeedsNoNewWrite(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn('account_schema', 5);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($connection));
        $connection->expects(self::never())->method('insert');
        $connection->expects(self::once())->method('close');

        new AccountDatabase(static fn (): Connection => $connection, static fn (): string => 'fixture DDL')->prepare();
    }

    /** @return iterable<string, array{bool}> */
    public static function unavailableStores(): iterable
    {
        yield 'wrong schema' => [true];
        yield 'driver failure' => [false];
    }
}
