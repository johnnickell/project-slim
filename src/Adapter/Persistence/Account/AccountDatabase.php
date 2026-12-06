<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PDO;
use RuntimeException;

/**
 * Class AccountDatabase
 *
 * Opens the checkout's local SQLite account database.
 */
final readonly class AccountDatabase
{
    private const int SCHEMA = 1;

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
     * Opens prepared storage without accidentally creating an empty database
     */
    public function open(): Connection
    {
        if (!is_file($this->path)) {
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
     * Applies the checkout's first migration once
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

                if ($version !== 0) {
                    throw new RuntimeException('Account storage schema does not match this checkout.');
                }

                // DBAL executeStatement can use a prepared statement; PDO::exec applies the whole migration script.
                $native = $connection->getNativeConnection();
                if (!$native instanceof PDO || $native->exec($sql) === false) {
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
