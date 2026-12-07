<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\FirstAdminClaim;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class PostgresFirstAdminClaim
 */
final readonly class PostgresFirstAdminClaim implements FirstAdminClaim
{
    /**
     * Constructs PostgresFirstAdminClaim
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function get(): ?UserId
    {
        $id = $this->connection->fetchOne('SELECT user_id FROM account_first_admin WHERE singleton = 1');

        return is_string($id) ? UserId::fromString($id) : null;
    }

    /**
     * @inheritDoc
     */
    public function record(UserId $id): void
    {
        $this->connection->insert('account_first_admin', ['singleton' => 1, 'user_id' => $id->toString()]);
    }
}
