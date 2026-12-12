<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use LogicException;

/**
 * Class PostgresRoleWriteTransaction
 */
final class PostgresRoleWriteTransaction implements TransactionalUnitOfWork
{
    private bool $prepared = false;
    /** @var (Closure(): void)|null */
    private ?Closure $verifyPrincipal = null;

    /**
     * Constructs PostgresRoleWriteTransaction
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Starts admission and keeps the grant until the package handler commits or the request fails
     *
     * @phpstan-param callable(): void   $authorize
     * @phpstan-param Closure(): void    $verifyPrincipal
     * @phpstan-param callable(): Result $handle
     *
     * @template Result
     *
     * @return Result
     */
    public function withAdmission(callable $authorize, Closure $verifyPrincipal, callable $handle): mixed
    {
        if ($this->connection->isTransactionActive()) {
            throw new LogicException('Role write admission must open the outer transaction.');
        }

        $this->connection->beginTransaction();
        try {
            PostgresAccountUnitOfWork::configureWriter($this->connection);
            $authorize();
            $this->verifyPrincipal = $verifyPrincipal;

            return $handle();
        } finally {
            $this->verifyPrincipal = null;
            $this->prepared = false;
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    /**
     * Acquires the account writer fence only after the Action has validated its complete intent
     */
    public function fence(): void
    {
        $verifyPrincipal = $this->verifyPrincipal ?? throw new AuthenticationRequired();
        $this->verifyPrincipal = null;
        PostgresAccountUnitOfWork::lockWriter($this->connection);
        $verifyPrincipal();
        $this->prepared = true;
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
        $result = $operation();
        $this->connection->commit();

        return $result;
    }

    /**
     * @inheritDoc
     */
    public function isClosed(): bool
    {
        return !$this->connection->isConnected();
    }
}
