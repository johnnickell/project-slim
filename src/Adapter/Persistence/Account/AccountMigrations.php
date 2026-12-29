<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\Migration\Version00001;
use App\Adapter\Persistence\Account\Migration\Version00002;
use App\Adapter\Persistence\Account\Migration\Version00003;
use App\Adapter\Persistence\Account\Migration\Version00004;
use App\Adapter\Persistence\Account\Migration\Version00005;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use RuntimeException;

/**
 * Class AccountMigrations
 *
 * Applies or adopts the owned PostgreSQL history in one operator transaction.
 */
final class AccountMigrations
{
    public const int SCHEMA = 5;
    public const array VERSIONS = [
        Version00001::class, Version00002::class, Version00003::class, Version00004::class, Version00005::class
    ];

    private const string HISTORY = 'doctrine_migration_versions';

    /**
     * Checks the supported marker and committed history without initializing storage
     */
    public static function isCurrent(Connection $connection): bool
    {
        return $connection->fetchFirstColumn('SELECT version FROM account_schema') === [self::SCHEMA]
            && self::history($connection) === self::VERSIONS;
    }

    /**
     * Verifies the starting structure, then applies or adopts only the known versions
     *
     * @phpstan-param (Closure(Connection): void)|null $import
     */
    public static function run(Connection $connection, ?Closure $import, bool $baseline): void
    {
        $connection->transactional(static function (Connection $connection) use ($import, $baseline): void {
            $connection->executeStatement("SET LOCAL lock_timeout = '5s'");
            $connection->executeQuery('SELECT pg_advisory_xact_lock(739121, 1)');
            if ($connection->fetchOne('SELECT cardinality(current_schemas(false))') !== 1) {
                throw new AccountMigrationException('Account migration requires one target schema on the search path.');
            }

            $structureSql = self::read('postgresql-structure.sql');
            /** @var array<int|'history', array<string, string>> $expected */
            $expected = json_decode(self::read('postgresql-structure.json'), true, flags: JSON_THROW_ON_ERROR);
            $actual = self::structure($connection, $structureSql);
            $history = array_filter(
                $actual,
                static fn (string $key): bool => str_starts_with($key, 'history '),
                ARRAY_FILTER_USE_KEY
            );
            if ($history !== []) {
                self::verify($history, $expected['history']);
            }

            $legacy = array_diff_key($actual, $history);
            $version = self::checkedVersion($connection, $legacy, $expected);
            $tracked = $history !== [];
            $expectedHistory = array_slice(self::VERSIONS, 0, $version);
            if ($tracked && ($version === 0 || self::history($connection) !== $expectedHistory)) {
                throw new AccountMigrationException('Doctrine history does not match the verified account schema.');
            }

            if ($baseline && ($tracked || $version === 0)) {
                throw new AccountMigrationException('Baseline requires a known schema without Doctrine history.');
            }

            if ($import !== null && ($tracked || $version !== 0)) {
                throw new AccountMigrationException('SQLite import requires an empty PostgreSQL destination.');
            }

            if (!$baseline && !$tracked && $version !== 0) {
                throw new AccountMigrationException('No Doctrine history. Rerun with --baseline.');
            }

            if ($tracked && $version === self::SCHEMA) {
                return;
            }

            self::migrate($connection, $import, $tracked, $version);
            self::verify(self::structure($connection, $structureSql), $expected[self::SCHEMA] + $expected['history']);
            if (!self::isCurrent($connection)) {
                throw new AccountMigrationException('Doctrine did not record the complete account history.');
            }
        });
    }

    /**
     * Returns the verified installed version, or zero for an empty application schema
     *
     * @phpstan-param array<string, string> $actual
     * @phpstan-param array<int|'history', array<string, string>> $expected
     */
    private static function checkedVersion(Connection $connection, array $actual, array $expected): int
    {
        if ($actual === []) {
            return 0;
        }

        if ($connection->fetchOne("SELECT to_regclass('account_schema') IS NULL")) {
            throw new AccountMigrationException('Target is not empty and has no account schema marker.');
        }

        $versions = $connection->fetchFirstColumn('SELECT version FROM account_schema');
        $version = $versions[0] ?? null;
        if (count($versions) !== 1 || !is_int($version) || !isset($expected[$version])) {
            throw new AccountMigrationException('Unsupported PostgreSQL account schema marker.');
        }

        self::verify($actual, $expected[$version]);

        return $version;
    }

    /**
     * Uses Doctrine to record the verified prefix and apply the pending migrations
     *
     * @phpstan-param (Closure(Connection): void)|null $import
     */
    private static function migrate(Connection $connection, ?Closure $import, bool $tracked, int $version): void
    {
        $configuration = new ConfigurationArray([
            'migrations'     => self::VERSIONS,
            'table_storage'  => ['table_name' => self::HISTORY],
            'all_or_nothing' => true
        ]);
        $factory = DependencyFactory::fromConnection($configuration, new ExistingConnection($connection));
        $storage = $factory->getMetadataStorage();
        if (!$tracked) {
            $storage->ensureInitialized();
            foreach (array_slice(self::VERSIONS, 0, $version) as $class) {
                $storage->complete(new ExecutionResult(new Version($class), Direction::UP, new DateTimeImmutable()));
            }
        }

        if ($import !== null) {
            $repository = $factory->getMigrationRepository();
            $migration = $repository->getMigration(new Version(Version00001::class))->getMigration();
            assert($migration instanceof Version00001);
            $migration->importBeforeTriggers($import);
        }

        $latest = new Version(self::VERSIONS[self::SCHEMA - 1]);
        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($latest);
        $factory->getMigrator()->migrate($plan, new MigratorConfiguration()->setAllOrNothing(true));
        if ($import !== null) {
            // Preserve the shipped SQLite import outcome, not a backfill for PostgreSQL upgrades.
            $connection->executeStatement(self::read('postgresql-import-grants.sql'));
        }
    }

    /**
     * Reads the ordered migration identifiers
     *
     * @return list<mixed>
     */
    private static function history(Connection $connection): array
    {
        return $connection->fetchFirstColumn('SELECT version FROM '.self::HISTORY.' ORDER BY version');
    }

    /**
     * Returns a fingerprint for each group of catalog definitions
     *
     * @return array<string, string>
     */
    private static function structure(Connection $connection, string $sql): array
    {
        /** @var array<string, string> $catalog */
        $catalog = $connection->fetchAllKeyValue($sql);

        return array_map(static fn (string $definition): string => hash('sha256', $definition), $catalog);
    }

    /**
     * Reports only the affected object categories, never definitions or data
     *
     * @param array<string, string> $actual
     * @param array<string, string> $expected
     */
    private static function verify(array $actual, array $expected): void
    {
        $changed = array_diff_assoc($actual, $expected) + array_diff_assoc($expected, $actual);
        if ($changed !== []) {
            $categories = implode(', ', array_keys($changed));
            throw new AccountMigrationException('Unexpected PostgreSQL schema drift: '.$categories.'.');
        }
    }

    /**
     * Reads a shipped PostgreSQL migration asset
     */
    private static function read(string $name): string
    {
        $contents = file_get_contents(dirname(__DIR__, 4).'/migrations/'.$name);
        if ($contents === false || trim($contents) === '') {
            throw new RuntimeException('Could not read the PostgreSQL migration assets.');
        }

        return $contents;
    }
}
