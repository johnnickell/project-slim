<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use LogicException;
use RuntimeException;

/**
 * Class PostgresAuditEvidenceRepository
 */
final readonly class PostgresAuditEvidenceRepository implements AuditEvidenceRepository
{
    /**
     * Constructs PostgresAuditEvidenceRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function add(AuditEvidence $evidence): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Account audit requires an enclosing transaction.');
        }

        $payload = $evidence->toArray();
        $inserted = $this->connection->insert('account_audit', [
            'id'       => $payload['id'],
            'evidence' => json_encode($payload, JSON_THROW_ON_ERROR)
        ]);
        if ($inserted !== 1) {
            throw new RuntimeException('Account audit insert did not add a record.');
        }
    }
}
