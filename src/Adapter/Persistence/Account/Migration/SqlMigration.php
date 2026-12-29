<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use RuntimeException;

/**
 * Class SqlMigration
 *
 * Applies one owned PostgreSQL DDL file.
 */
abstract class SqlMigration extends AbstractMigration
{
    protected const string FILE = '';

    /**
     * @inheritDoc
     */
    final public function up(Schema $schema): void
    {
        $this->apply(static::FILE);
    }

    /**
     * Executes a shipped SQL file in the Doctrine transaction
     */
    final protected function apply(string $filename): void
    {
        $sql = file_get_contents(dirname(__DIR__, 5).'/migrations/'.$filename);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Could not read the PostgreSQL migration.');
        }

        // PostgreSQL PDO cannot send a multi-statement file through Doctrine's query executor.
        $this->connection->executeStatement($sql);
    }
}
