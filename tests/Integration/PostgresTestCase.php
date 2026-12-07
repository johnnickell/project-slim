<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

abstract class PostgresTestCase extends TestCase
{
    private ?Connection $fixture = null;
    private string $schema;

    protected function postgres(bool $prepare = true): AccountDatabase
    {
        // Never use the application's DATABASE_URL, even when it points at a development store.
        $params = [
            'driver' => 'pdo_pgsql', 'host' => 'postgres_test', 'dbname' => 'slim_test',
            'user' => 'slim_test', 'password' => 'fixture-only'
        ];
        $this->fixture = DriverManager::getConnection($params);
        $schema = $this->schema = 'slim_test_'.bin2hex(random_bytes(8));
        $this->fixture->executeStatement('CREATE SCHEMA '.$schema);
        $database = new AccountDatabase(static function () use ($params, $schema): Connection {
            $connection = DriverManager::getConnection($params);
            $connection->executeStatement('SET search_path = '.$schema);

            return $connection;
        });
        if ($prepare) {
            $database->prepare();
        }

        return $database;
    }

    protected function tearDown(): void
    {
        if ($this->fixture !== null) {
            $this->fixture->executeStatement('DROP SCHEMA '.$this->schema.' CASCADE');
            $this->fixture->close();
        }
    }
}
