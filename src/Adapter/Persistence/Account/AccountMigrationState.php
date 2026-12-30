<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\Exception\AccountMigrationException;
use App\Adapter\Persistence\Migration\PostgresMigrations;

/**
 * Class AccountMigrationState
 *
 * Decides whether a PostgreSQL snapshot is safe to migrate or adopt.
 *
 * @internal
 */
final class AccountMigrationState
{
    /**
     * Returns the verified installed version, or zero for an empty application schema
     *
     * @param array<string, string> $actual
     * @param list<mixed>|null $markers Null means there is no marker table
     * @param array<int|'history', array<string, string>> $expected
     */
    public static function checkedVersion(array $actual, ?array $markers, array $expected): int
    {
        if ($actual === []) {
            return 0;
        }

        if ($markers === null) {
            throw new AccountMigrationException('Target is not empty and has no account schema marker.');
        }

        $version = $markers[0] ?? null;
        if (count($markers) !== 1 || !is_int($version) || !isset($expected[$version])) {
            throw new AccountMigrationException('Unsupported PostgreSQL account schema marker.');
        }

        self::verify($actual, $expected[$version]);

        return $version;
    }

    /**
     * Validates the history and operator mode before any writes
     *
     * @phpstan-param list<mixed>|null $history Null means no Doctrine history table
     */
    public static function needsMigration(int $version, ?array $history, bool $baseline, bool $import): bool
    {
        $tracked = $history !== null;
        $expectedHistory = array_slice(PostgresMigrations::VERSIONS, 0, $version);
        if ($tracked && ($version === 0 || $history !== $expectedHistory)) {
            throw new AccountMigrationException('Doctrine history does not match the verified account schema.');
        }

        if ($baseline && ($tracked || $version === 0)) {
            throw new AccountMigrationException('Baseline requires a known schema without Doctrine history.');
        }

        if ($import && ($tracked || $version !== 0)) {
            throw new AccountMigrationException('SQLite import requires an empty PostgreSQL destination.');
        }

        if (!$baseline && !$tracked && $version !== 0) {
            throw new AccountMigrationException('No Doctrine history. Rerun with --baseline.');
        }

        return !$tracked || $version !== AccountMigrations::SCHEMA;
    }

    /**
     * Reports only the affected object categories, never definitions or data
     *
     * @param array<string, string> $actual
     * @param array<string, string> $expected
     */
    public static function verify(array $actual, array $expected): void
    {
        $changed = array_diff_assoc($actual, $expected) + array_diff_assoc($expected, $actual);
        if ($changed !== []) {
            $categories = implode(', ', array_keys($changed));
            throw new AccountMigrationException('Unexpected PostgreSQL schema drift: '.$categories.'.');
        }
    }
}
