<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use PDO;
use Pdo\Sqlite;
use RuntimeException;

/**
 * Class SqliteSnapshot
 *
 * Opens closed, standalone SQLite snapshots without writing to them
 */
final readonly class SqliteSnapshot
{
    /**
     * Constructs SqliteSnapshot
     *
     * @phpstan-param Closure(string): bool                             $isFile
     * @phpstan-param Closure(string): bool                             $isLink
     * @phpstan-param Closure(string): bool                             $fileExists
     * @phpstan-param Closure(string, null, null, array<int, int>): PDO $connect
     */
    public function __construct(
        private Closure $isFile = is_file(...),
        private Closure $isLink = is_link(...),
        private Closure $fileExists = file_exists(...),
        private Closure $connect = PDO::connect(...)
    ) {
    }

    /**
     * Opens a regular snapshot read-only and refuses journals requiring SQLite recovery
     */
    public function open(string $path): PDO
    {
        if (!str_starts_with($path, '/') || !($this->isFile)($path) || ($this->isLink)($path)) {
            throw new RuntimeException('Supply absolute paths to regular SQLite snapshots.');
        }
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (($this->fileExists)($path.$suffix) || ($this->isLink)($path.$suffix)) {
                throw new RuntimeException('Close legacy writers and create standalone SQLite snapshots.');
            }
        }

        $source = ($this->connect)('sqlite:'.$path, null, null, [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
        $integrity = $source->query('PRAGMA quick_check');
        if ($integrity === false || $integrity->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('SQLite snapshot integrity check failed.');
        }

        return $source;
    }
}
