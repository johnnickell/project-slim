<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\MalformedDsnException;
use Doctrine\DBAL\Tools\DsnParser;
use PDO;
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
    private const int SCHEMA = 5;

    /**
     * Constructs AccountDatabase
     *
     * @phpstan-param Closure(): Connection $connect
     * @phpstan-param Closure(string): (string|false) $readSql
     */
    public function __construct(private Closure $connect, private Closure $readSql = file_get_contents(...))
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
            if ($connection->fetchOne('SELECT version FROM account_schema') === self::SCHEMA) {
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
     * Creates schema and imports optional legacy data in one transaction
     *
     * @param (Closure(Connection): void)|null $import
     */
    public function prepare(?Closure $import = null): void
    {
        $directory = dirname(__DIR__, 4).'/migrations/';
        $sql = ($this->readSql)($directory.'postgresql-account.sql');
        $catalog = ($this->readSql)($directory.'postgresql-catalog.sql');
        $customRoles = ($this->readSql)($directory.'postgresql-custom-roles.sql');
        $roleAudit = ($this->readSql)($directory.'postgresql-role-audit.sql');
        $usersDirectory = ($this->readSql)($directory.'postgresql-users-directory.sql');
        $connection = null;
        try {
            $connection = ($this->connect)();
            $connection->transactional(static function (Connection $connection) use (
                $sql,
                $catalog,
                $customRoles,
                $roleAudit,
                $usersDirectory,
                $import
            ): void {
                // Serialize setup even before any application table exists.
                $connection->executeQuery('SELECT pg_advisory_xact_lock(739121, 1)');
                if ($connection->fetchOne("SELECT to_regclass('account_schema')") !== null) {
                    $version = $connection->fetchOne('SELECT version FROM account_schema');
                    if ($import !== null || !in_array($version, [1, 2, 3, 4, self::SCHEMA], true)) {
                        throw new RuntimeException('Import requires a new store; setup requires a supported schema.');
                    }

                    if ($version === 1) {
                        self::applySql($connection, $catalog);
                    }

                    if ($version < 3) {
                        self::applySql($connection, $customRoles);
                    }

                    if ($version < 4) {
                        self::applySql($connection, $roleAudit);
                    }

                    if ($version < self::SCHEMA) {
                        self::applySql($connection, $usersDirectory);
                    }

                    return;
                }

                self::applySql($connection, $sql);

                if ($import !== null) {
                    $import($connection);
                }

                // Import copies actual grants; only later first-admin claims should create new grants.
                $connection->executeStatement('CREATE TRIGGER account_first_admin_owned_session_permissions
                    AFTER INSERT ON account_first_admin FOR EACH ROW EXECUTE FUNCTION grant_first_admin_sessions()');
                $connection->insert('account_schema', ['version' => 1]);
                self::applySql($connection, $catalog);
                self::applySql($connection, $customRoles);
                self::applySql($connection, $roleAudit);
                self::applySql($connection, $usersDirectory);
            });
        } catch (Throwable) {
            throw new RuntimeException(
                'PostgreSQL account setup failed. For import, use an empty destination and check the SQLite snapshots.'
            );
        } finally {
            $connection?->close();
        }
    }

    /**
     * Applies the owned DDL in the current preparation transaction
     */
    private static function applySql(Connection $connection, string|false $sql): void
    {
        $native = $connection->getNativeConnection();
        if ($sql === false || !$native instanceof PDO || $native->exec($sql) === false) {
            throw new RuntimeException('Account schema setup failed.');
        }
    }
}
