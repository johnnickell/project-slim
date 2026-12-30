<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\Exception\AccountMigrationException;
use App\Adapter\Persistence\Migration\PostgresMigrations;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class AccountDatabaseTest
 */
final class AccountDatabaseTest extends TestCase
{
    /**
     * Refuses invalid and non-PostgreSQL endpoint configuration
     */
    #[DataProvider('invalidUrls')]
    public function testConfigurationRequiresAnExplicitPostgresTarget(string|false $url): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set DATABASE_URL to an explicit PostgreSQL URL with credentials and database.');

        AccountDatabase::configured($url);
    }

    /**
     * Lists inputs outside the explicit URL contract
     *
     * @return iterable<string, array{string|false}>
     */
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

    /**
     * Accepts a valid explicit URL without contacting its server
     */
    public function testValidConfigurationDoesNotContactTheServerUntilOpened(): void
    {
        self::assertInstanceOf(AccountDatabase::class, AccountDatabase::configured(
            'postgresql://fixture:fixture%2Bonly@db.invalid:5432/slim?sslmode=verify-full'
        ));
    }

    /**
     * Opens a connection only for the supported marker and complete committed history
     */
    public function testOpeningChecksThatSetupCommitted(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturnMap([
            ['SELECT version FROM account_schema', [], [], [5]],
            ['SELECT version FROM doctrine_migration_versions ORDER BY version', [], [], PostgresMigrations::VERSIONS]
        ]);

        self::assertSame($connection, new AccountDatabase(static fn (): Connection => $connection)->open());
    }

    /**
     * Closes unsupported connections and keeps driver details private
     */
    #[DataProvider('unavailableStores')]
    public function testUnavailableDatabaseClosesAndDoesNotDiscloseDriverFailure(string $state): void
    {
        $connection = $this->createMock(Connection::class);
        $schema = $connection->method('fetchFirstColumn');
        match ($state) {
            'incomplete history' => $schema->willReturn([5], []),
            'unsupported version' => $schema->willReturn([1]),
            default => $schema->willThrowException(new RuntimeException('private driver detail'))
        };
        $connection->expects(self::once())->method('close');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/\APostgreSQL account storage is unavailable or not prepared;.*\z/');

        new AccountDatabase(static fn (): Connection => $connection)->open();
    }

    /**
     * Lists states that must not enable account storage
     *
     * @return iterable<array{string}>
     */
    public static function unavailableStores(): iterable
    {
        yield ['driver failure'];
        yield ['unsupported version'];
        yield ['incomplete history'];
    }

    /**
     * Preserves a known migration refusal instead of replacing it with a generic diagnostic
     */
    public function testSetupPreservesAKnownMigrationRefusal(): void
    {
        $failure = new AccountMigrationException('No Doctrine history. Rerun with --baseline.');
        $connection = $this->createStub(Connection::class);
        $connection->method('transactional')->willThrowException($failure);
        $this->expectExceptionObject($failure);

        new AccountDatabase(static fn (): Connection => $connection)->prepare();
    }

    /**
     * Reports only valid SQLSTATEs, never the driver message
     */
    #[DataProvider('sqlStates')]
    public function testSetupFiltersDriverDiagnostics(?string $state, string $detail): void
    {
        $database = new AccountDatabase(static fn (): never => throw new DriverException(
            new class ('private driver detail', $state) extends AbstractException {
            },
            null
        ));

        $this->expectException(AccountMigrationException::class);
        $message = 'PostgreSQL account setup failed. Migration did not report success'.$detail;
        $message .= '. Inspect schema and history before retrying.';
        $this->expectExceptionMessageMatches('/\A'.preg_quote($message, '/').'\z/');

        $database->prepare();
    }

    /**
     * Lists driver codes and the permitted diagnostic suffix
     *
     * @return iterable<string, array{?string, string}>
     */
    public static function sqlStates(): iterable
    {
        yield 'valid' => ['23505', ' (SQLSTATE 23505)'];
        yield 'malformed' => ['unsafe detail', ''];
        yield 'absent' => [null, ''];
    }

    /**
     * Reports a private migration failure without returning its details to the operator
     */
    public function testSetupReportsFailureAndClosesTheConnection(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willThrowException(new RuntimeException('private driver detail'));
        $connection->expects(self::once())->method('close');
        $this->expectException(AccountMigrationException::class);
        $prefix = preg_quote('PostgreSQL account setup failed. Migration did not report success.', '/');
        $this->expectExceptionMessageMatches('/\A'.$prefix.' Inspect schema and history before retrying\.\z/');

        new AccountDatabase(static fn (): Connection => $connection)->prepare();
    }
}
