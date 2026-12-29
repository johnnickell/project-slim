<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;

/**
 * Class Version00001
 *
 * Creates the original PostgreSQL account and admission schema.
 */
final class Version00001 extends SqlMigration
{
    protected const string FILE = 'postgresql-account.sql';

    /** @var (Closure(Connection): void)|null */
    private ?Closure $import = null;

    /**
     * Registers the SQLite copy before the first-admin trigger exists
     *
     * @phpstan-param Closure(Connection): void $import
     */
    public function importBeforeTriggers(Closure $import): void
    {
        $this->import = $import;
    }

    /**
     * @inheritDoc
     */
    public function postUp(Schema $schema): void
    {
        ($this->import)?->__invoke($this->connection);
        $this->apply('postgresql-account-ready.sql');
    }
}
