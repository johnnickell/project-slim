<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\Exception\AccountMigrationException;
use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\MalformedDsnException;
use Doctrine\DBAL\Tools\DsnParser;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Class AccountDatabase
 *
 * Opens the configured PostgreSQL store, including a separate connection for admission.
 */
final readonly class AccountDatabase
{
    /**
     * Constructs AccountDatabase
     *
     * @phpstan-param Closure(): Connection $connect
     */
    public function __construct(private Closure $connect)
    {
    }

    /**
     * Creates a store for an explicit PostgreSQL endpoint without accepting driver overrides
     */
    public static function configured(#[SensitiveParameter] string|false $url): self
    {
        $pattern = '~\Apostgres(?:ql)?:// [A-Za-z0-9_.%-]+ : [A-Za-z0-9_.\~%+-]+ @
            [A-Za-z0-9.-]+ (?: :[1-9][0-9]{0,4} )? /[A-Za-z_][A-Za-z0-9_-]*
            (?: \?sslmode=(?:disable|require|verify-ca|verify-full) )? \z~x';
        if ($url === false || preg_match($pattern, $url) !== 1 || preg_match('/%(?![0-9a-fA-F]{2})|%00/', $url) === 1) {
            throw new RuntimeException('Set DATABASE_URL to an explicit PostgreSQL URL with credentials and database.');
        }

        try {
            $params = new DsnParser(['postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'])->parse($url);
        } catch (MalformedDsnException) {
            throw new RuntimeException('Set DATABASE_URL to an explicit PostgreSQL URL with credentials and database.');
        }

        return new self(static fn (): Connection => DriverManager::getConnection($params));
    }

    /**
     * Opens only prepared storage
     */
    public function open(): Connection
    {
        $connection = null;
        try {
            $connection = ($this->connect)();
            if (AccountMigrations::isCurrent($connection)) {
                return $connection;
            }
        } catch (Throwable) {
            // Connection exceptions may carry configuration values or SQL details.
        }

        $connection?->close();
        throw new RuntimeException(
            'PostgreSQL account storage is unavailable or not prepared; check DATABASE_URL and run account setup.'
        );
    }

    /**
     * Applies migrations or adopts PostgreSQL history without changing existing grants
     *
     * @param (Closure(Connection): void)|null $import
     */
    public function prepare(?Closure $import = null, bool $baseline = false): void
    {
        $connection = null;
        try {
            $connection = ($this->connect)();
            AccountMigrations::run($connection, $import, $baseline);
        } catch (AccountMigrationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            $state = $failure instanceof DriverException ? $failure->getSQLState() : null;
            $detail = $state !== null && preg_match('/\A[0-9A-Z]{5}\z/', $state) === 1 ? " (SQLSTATE $state)" : '';
            $message = 'PostgreSQL account setup failed. Migration did not report success'.$detail.'.';
            throw new AccountMigrationException($message.' Inspect schema and history before retrying.');
        } finally {
            $connection?->close();
        }
    }
}
