<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use LogicException;

/**
 * Class SqliteAccountUnitOfWork
 *
 * Serializes local account writers before reading their predecessor state.
 */
final readonly class SqliteAccountUnitOfWork implements TransactionalUnitOfWork
{
    /**
     * Constructs SqliteAccountUnitOfWork
     */
    public function __construct(private Connection $connection, private ?Closure $admit = null)
    {
    }

    /**
     * @inheritDoc
     */
    public function commitTransactional(callable $operation): mixed
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('The account unit of work must own the outer transaction.');
        }

        return $this->connection->transactional(function (Connection $connection) use ($operation): mixed {
            // SQLite acquires the write lock even when the statement changes no rows.
            $connection->executeStatement('DELETE FROM account_write_fence WHERE id = 0');
            if ($this->admit !== null) {
                ($this->admit)();
            }

            return $operation();
        });
    }

    /**
     * @inheritDoc
     */
    public function isClosed(): bool
    {
        return !$this->connection->isConnected();
    }
}
