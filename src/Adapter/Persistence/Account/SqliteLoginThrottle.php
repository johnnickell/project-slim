<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use RuntimeException;
use SensitiveParameter;

/**
 * Class SqliteLoginThrottle
 *
 * Commits admission independently so a rejected password cannot refund attempts.
 */
final readonly class SqliteLoginThrottle implements LoginThrottle
{
    /**
     * Constructs SqliteLoginThrottle
     *
     * @param Closure $openAdmission Each operation owns a separate connection
     *
     * @phpstan-param Closure(): Connection $openAdmission
     */
    public function __construct(
        private Closure $openAdmission,
        #[SensitiveParameter] private string $key,
        private Clock $clock
    ) {
    }

    /**
     * Uses the separately prepared admission database without creating it during a request
     *
     * @phpstan-param Closure(array{driver: 'pdo_sqlite', path: string}): Connection $connectSqlite
     */
    public static function forPreparedFile(
        string $path,
        #[SensitiveParameter] string $key,
        Clock $clock,
        Closure $connectSqlite = DriverManager::getConnection(...)
    ): self {
        return new self(static function () use ($path, $connectSqlite): Connection {
            if (!is_file($path)) {
                throw new RuntimeException('Account admission has not been prepared.');
            }

            return $connectSqlite(['driver' => 'pdo_sqlite', 'path' => $path]);
        }, $key, $clock);
    }

    /**
     * Creates the private admission database from the setup CLI
     *
     * @phpstan-param Closure(array{driver: 'pdo_sqlite', path: string}): Connection $connectSqlite
     */
    public static function prepare(string $path, Closure $connectSqlite = DriverManager::getConnection(...)): void
    {
        $db = $connectSqlite(['driver' => 'pdo_sqlite', 'path' => $path]);
        try {
            $db->executeStatement('PRAGMA busy_timeout = 5000');
            $db->executeStatement(
                'CREATE TABLE IF NOT EXISTS attempt (bucket TEXT NOT NULL, at INTEGER NOT NULL) STRICT'
            );
            $db->executeStatement('CREATE INDEX IF NOT EXISTS attempt_bucket ON attempt(bucket, at)');
        } finally {
            $db->close();
        }
    }

    /**
     * @inheritDoc
     */
    public function allows(EmailAddress $email): bool
    {
        return $this->admit('email:'.$email->canonical(), 5);
    }

    /**
     * Checks the work limit before dispatch, separately from email admission inside the package
     */
    public function allowsEndpoint(string $operation): bool
    {
        return $this->admit('endpoint:'.$operation, 300);
    }

    /**
     * Applies and charges one rolling budget without storing raw identity values
     */
    private function admit(string $name, int $limit): bool
    {
        $db = ($this->openAdmission)();
        try {
            $db->executeStatement('PRAGMA busy_timeout = 1000');

            return $db->transactional(function (Connection $db) use ($name, $limit): bool {
                $now = $this->clock->now()->getTimestamp();
                $db->executeStatement('DELETE FROM attempt WHERE at <= ?', [$now - 900]);
                $bucket = hash_hmac('sha256', $name, $this->key);
                $count = $db->fetchOne('SELECT count(*) FROM attempt WHERE bucket = ?', [$bucket]);
                if (!is_int($count)) {
                    throw new RuntimeException('Account admission returned an invalid count.');
                }

                if ($count >= $limit) {
                    return false;
                }

                $db->insert('attempt', ['bucket' => $bucket, 'at' => $now]);

                return true;
            });
        } finally {
            $db->close();
        }
    }
}
