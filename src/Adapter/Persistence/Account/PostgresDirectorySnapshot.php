<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use Closure;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use LogicException;

/**
 * Class PostgresDirectorySnapshot
 */
final readonly class PostgresDirectorySnapshot implements QueryFilter
{
    /**
     * Constructs PostgresDirectorySnapshot
     *
     * @phpstan-param Closure(): Connection $connection
     */
    public function __construct(private Closure $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function process(QueryMessage $queryMessage, callable $next): void
    {
        $query = $queryMessage->payload();
        if (!$query instanceof ListDirectoryUsers && !$query instanceof GetDirectoryUser) {
            $next($queryMessage);

            return;
        }

        $connection = ($this->connection)();
        if ($connection->isTransactionActive()) {
            throw new LogicException('Directory reads require their own PostgreSQL snapshot.');
        }

        $connection->transactional(static function (Connection $connection) use ($queryMessage, $next): void {
            $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $next($queryMessage);
        });
    }
}
