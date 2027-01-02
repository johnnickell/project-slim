<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use LogicException;

/**
 * Class PostgresAccountUnitOfWork
 *
 * Serializes local account writers before reading their predecessor state.
 */
final readonly class PostgresAccountUnitOfWork implements TransactionalUnitOfWork
{
    /**
     * Constructs PostgresAccountUnitOfWork
     */
    public function __construct(
        private Connection $connection,
        private ?Closure $admit = null,
        private ?TransactionalUnitOfWork $transaction = null
    ) {
    }

    /**
     * Sets the account write transaction policy before its first query
     */
    public static function configureWriter(Connection $connection): void
    {
        // READ COMMITTED lets the waiting writer see the previous owner's committed state.
        $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $connection->executeStatement("SET LOCAL lock_timeout = '5s'");
    }

    /**
     * Acquires the shared account writer fence before reading predecessor state
     */
    public static function lockWriter(Connection $connection): void
    {
        $connection->executeStatement('LOCK TABLE account_write_fence IN EXCLUSIVE MODE');
    }

    /**
     * @inheritDoc
     */
    public function commitTransactional(callable $operation): mixed
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('The account unit of work must own the outer transaction.');
        }

        $write = function () use ($operation): mixed {
            self::configureWriter($this->connection);
            self::lockWriter($this->connection);
            if ($this->admit !== null) {
                ($this->admit)();
            }

            return $operation();
        };

        if ($this->transaction !== null) {
            return $this->transaction->commitTransactional($write);
        }

        return $this->connection->transactional($write);
    }

    /**
     * @inheritDoc
     */
    public function isClosed(): bool
    {
        return $this->transaction?->isClosed() ?? !$this->connection->isConnected();
    }
}
