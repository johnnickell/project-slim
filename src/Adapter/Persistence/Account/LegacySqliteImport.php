<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PDO;
use Pdo\Sqlite;
use RuntimeException;

/**
 * Class LegacySqliteImport
 *
 * Copies the shipped SQLite account and admission snapshots into a new store.
 */
final class LegacySqliteImport
{
    private const array ACCOUNT_COLUMNS = [
        'account_role'                     => 'id, name, revision, created_at, updated_at',
        'account_user'                     => 'id, email, canonical_email, state, created_at, updated_at, password_hash,
            authentication_version, authentication_revision, assignment_revision, canonical_email_revision, role_id',
        'account_first_admin'              => 'singleton, user_id',
        'account_owned_session_permission' => 'user_id, permission',
        'account_refresh_session'          => 'id, user_id, digest, created_at, last_activity_at, idle_expires_at,
            absolute_expires_at, authentication_version, remembered, revision, revoked',
        'account_refresh_history'          => 'session_id, revision, digest',
        'account_activation_grant'         => 'sequence, id, user_id, origin, digest, expires_at, consumed_at,
            revoked_at, revision, delivery_id, email, ciphertext, status, due_at, claim_token, claimed_at,
            lease_until, attempts, last_attempt_at, last_outcome_at, last_failure',
        'account_password_reset'           => 'sequence, id, user_id, authentication_version, canonical_email_revision,
            digest, expires_at, consumed_at, revoked_at, revision, delivery_id, email, ciphertext, status, due_at,
            claim_token, claimed_at, lease_until, attempts, last_attempt_at, last_outcome_at, last_failure'
    ];

    /**
     * Reads closed standalone snapshots and imports them without modifying either file
     *
     * @phpstan-param (Closure(string): PDO)|null $openSnapshot Opens a validated, read-only snapshot
     */
    public static function run(
        AccountDatabase $database,
        string $accountPath,
        string $admissionPath,
        ?Closure $openSnapshot = null
    ): void {
        $openSnapshot ??= self::openSnapshot(...);
        $account = $openSnapshot($accountPath);
        $admission = $openSnapshot($admissionPath);
        $version = $account->query('PRAGMA user_version');
        if ($version === false || $version->fetchColumn() !== 3) {
            throw new RuntimeException('Import requires a version 3 SQLite account snapshot.');
        }

        $database->prepare(static function (Connection $target) use ($account, $admission): void {
            foreach (self::ACCOUNT_COLUMNS as $table => $columns) {
                self::copy($account, $target, $table, $columns);
            }
            self::copy($admission, $target, 'attempt', 'bucket, at');

            foreach (['account_activation_grant', 'account_password_reset'] as $table) {
                $target->executeQuery("SELECT setval(pg_get_serial_sequence('$table', 'sequence'),
                    GREATEST(COALESCE(MAX(sequence), 0), 1), COALESCE(MAX(sequence) > 0, FALSE)) FROM $table");
            }
        });
    }

    /**
     * Opens a regular snapshot read-only and refuses journals requiring SQLite recovery
     */
    private static function openSnapshot(string $path): PDO
    {
        if (!str_starts_with($path, '/') || !is_file($path) || is_link($path)) {
            throw new RuntimeException('Supply absolute paths to regular SQLite snapshots.');
        }
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (file_exists($path.$suffix) || is_link($path.$suffix)) {
                throw new RuntimeException('Close legacy writers and create standalone SQLite snapshots.');
            }
        }

        $source = new PDO('sqlite:'.$path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
        $integrity = $source->query('PRAGMA quick_check');
        if ($integrity === false || $integrity->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('SQLite snapshot integrity check failed.');
        }

        return $source;
    }

    /**
     * Inserts explicit columns without using source-controlled SQL identifiers
     */
    private static function copy(PDO $source, Connection $target, string $table, string $columns): void
    {
        $placeholders = implode(', ', array_fill(0, substr_count($columns, ',') + 1, '?'));
        $insert = $target->prepare("INSERT INTO $table ($columns) VALUES ($placeholders)");
        $rows = $source->query("SELECT $columns FROM $table");
        if ($rows === false) {
            throw new RuntimeException('Could not read the shipped SQLite schema.');
        }

        while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
            foreach ($row as $index => $value) {
                $insert->bindValue($index + 1, $value, match (true) {
                    $value === null => ParameterType::NULL,
                    is_int($value)  => ParameterType::INTEGER,
                    default         => ParameterType::STRING
                });
            }
            $insert->executeStatement();
        }
    }
}
