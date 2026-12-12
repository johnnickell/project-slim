<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use LogicException;
use Throwable;

/**
 * Class PostgresRoleWriteTransaction
 */
final class PostgresRoleWriteTransaction implements TransactionalUnitOfWork
{
    private bool $prepared = false;

    /**
     * Constructs PostgresRoleWriteTransaction
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Starts a fenced transaction for admission and hands its commit to the package handler
     *
     * @param callable(): Admission       $admit
     * @param callable(Admission): Result $handle
     *
     * @template Admission
     * @template Result
     *
     * @return Result
     */
    public function withAdmission(callable $admit, callable $handle): mixed
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('Role write admission must open the outer transaction.');
        }

        $this->connection->beginTransaction();
        try {
            PostgresAccountUnitOfWork::lockWriter($this->connection);
            $admission = $admit();
        } catch (Throwable $failure) {
            $this->connection->rollBack();
            throw $failure;
        }

        $this->prepared = true;
        try {
            return $handle($admission);
        } finally {
            $this->discardPrepared();
        }
    }

    /**
     * @inheritDoc
     */
    public function commitTransactional(callable $operation): mixed
    {
        if (!$this->prepared || !$this->connection->isTransactionActive()) {
            throw new AuthenticationRequired();
        }

        // Consume admission before running application code, including any nested dispatch.
        $this->prepared = false;
        try {
            $result = $operation();
            $this->connection->commit();

            return $result;
        } catch (Throwable $failure) {
            $this->rollBackIfActive();
            throw $failure;
        }
    }

    /**
     * @inheritDoc
     */
    public function isClosed(): bool
    {
        return !$this->connection->isConnected();
    }

    /**
     * Checks for unused admission and reverts its transaction
     */
    private function discardPrepared(): void
    {
        if ($this->prepared) {
            $this->prepared = false;
            $this->connection->rollBack();
        }
    }

    /**
     * Checks for an active transaction before rollback
     */
    private function rollBackIfActive(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }
}
