<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PDO;
use RuntimeException;
use SensitiveParameter;

/**
 * Class AccountDatabase
 *
 * Opens the configured durable SQLite account database.
 */
final readonly class AccountDatabase
{
    private const int SCHEMA = 3;

    /**
     * Constructs AccountDatabase
     *
     * @phpstan-param Closure(array{driver: 'pdo_sqlite', path: string}): Connection $connectSqlite
     */
    public function __construct(
        private string $path,
        private Closure $connectSqlite = DriverManager::getConnection(...)
    ) {
    }

    /**
     * Creates a database for one unambiguous on-disk target, distinct from admission storage
     *
     * @phpstan-param Closure(string): (array<string, int>|false) $inspectFile
     * @phpstan-param Closure(string): (string|false) $resolvePath
     */
    public static function configured(
        #[SensitiveParameter] string|false $url,
        string $privateDirectory,
        Closure $inspectFile = lstat(...),
        Closure $resolvePath = realpath(...),
        bool $requirePrepared = false
    ): self {
        if (
            $url === false
            || preg_match('~\Asqlite:///((?:/[a-zA-Z0-9_.-]+)+)\z~', $url, $matches) !== 1
            || preg_match('~/(?:\.|\.\.)(?:/|$)~', $matches[1]) === 1
        ) {
            throw new RuntimeException('Set DATABASE_URL to an absolute on-disk SQLite URL.');
        }

        $path = $matches[1];
        $privateDirectory = AccountSettings::privateDirectory($privateDirectory);
        $admission = $privateDirectory.'/admission.sqlite';
        $parent = $resolvePath(dirname($path));
        if (
            $path === $admission
            || (basename($path) === 'admission.sqlite'
                && $parent !== false && $parent === $resolvePath($privateDirectory))
        ) {
            throw new RuntimeException('Account and admission storage must be separate.');
        }

        $accountFile = @$inspectFile($path);
        if ($accountFile !== false && ($accountFile['mode'] & 0170000) !== 0100000) {
            throw new RuntimeException('Account storage must be a regular SQLite file.');
        }

        // Inspect the directory entry itself; a dangling link is not an absent file.
        $admissionFile = @$inspectFile($admission);
        if ($admissionFile !== false && ($admissionFile['mode'] & 0170000) !== 0100000) {
            throw new RuntimeException('Admission storage must be a regular SQLite file.');
        }

        if ($requirePrepared && ($accountFile === false || $admissionFile === false)) {
            throw new RuntimeException('Both SQLite files must exist after preparation.');
        }

        if (
            $accountFile !== false && $admissionFile !== false
            && $accountFile['dev'] === $admissionFile['dev'] && $accountFile['ino'] === $admissionFile['ino']
        ) {
            throw new RuntimeException('Account and admission storage must be separate.');
        }

        return new self($path);
    }

    /**
     * Reports whether the selected file is present without opening it
     */
    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Opens prepared storage without accidentally creating an empty database
     */
    public function open(): Connection
    {
        if (!$this->exists()) {
            throw new RuntimeException('Account storage has not been prepared.');
        }

        $connection = $this->connect();
        if ($connection->fetchOne('PRAGMA user_version') !== self::SCHEMA) {
            $connection->close();
            throw new RuntimeException('Account storage schema does not match this checkout.');
        }

        return $connection;
    }

    /**
     * Applies the initial account schema and any pending password reset migration
     */
    public function prepare(string $migration): void
    {
        $sql = @file_get_contents($migration);
        if ($sql === false) {
            throw new RuntimeException('Account migration could not be read.');
        }

        $connection = $this->connect();
        try {
            $connection->transactional(static function (Connection $connection) use ($sql): void {
                // Reserve SQLite's writer slot before reading the version, including on a concurrent setup.
                $connection->executeStatement(
                    'CREATE TABLE IF NOT EXISTS account_write_fence (id INTEGER PRIMARY KEY)'
                );
                $version = $connection->fetchOne('PRAGMA user_version');
                if ($version === self::SCHEMA) {
                    return;
                }

                if ($version !== 0 && $version !== 1 && $version !== 2) {
                    throw new RuntimeException('Account storage schema does not match this checkout.');
                }

                // PDO::exec applies each whole migration script on the same fenced connection.
                $native = $connection->getNativeConnection();
                $migrations = dirname(__DIR__, 4).'/migrations/';
                $reset = file_get_contents($migrations.'002-password-reset.sql');
                $sessions = file_get_contents($migrations.'003-owned-session-permissions.sql');
                if (
                    !$native instanceof PDO || $reset === false || $sessions === false
                    || ($version === 0 && $native->exec($sql) === false)
                    || ($version < 2 && $native->exec($reset) === false) || $native->exec($sessions) === false
                ) {
                    throw new RuntimeException('Account migration failed.');
                }

                $connection->executeStatement('PRAGMA user_version = '.self::SCHEMA);
            });
        } finally {
            $connection->close();
        }
    }

    /**
     * Applies the connection-local SQLite safety settings
     */
    private function connect(): Connection
    {
        $connection = ($this->connectSqlite)(['driver' => 'pdo_sqlite', 'path' => $this->path]);
        $connection->executeStatement('PRAGMA busy_timeout = 5000');
        $connection->executeStatement('PRAGMA foreign_keys = ON');

        return $connection;
    }
}
