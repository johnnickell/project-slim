<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use LogicException;

/**
 * Class PostgresBootstrapEvidenceRepository
 *
 * Guards installation eligibility and retains the original bootstrap independently of account rows.
 */
final readonly class PostgresBootstrapEvidenceRepository implements BootstrapEvidenceRepository
{
    /**
     * Constructs PostgresBootstrapEvidenceRepository
     */
    public function __construct(private Connection $connection, private RoleId $superAdminRoleId)
    {
    }

    /**
     * @inheritDoc
     */
    public function getEligibilityUnderGuard(): BootstrapEligibility
    {
        if (!$this->connection->isTransactionActive()) {
            return BootstrapEligibility::UNKNOWN;
        }

        PostgresAccountUnitOfWork::lockWriter($this->connection);
        if (!AccountMigrations::isCurrent($this->connection)) {
            return BootstrapEligibility::UNKNOWN;
        }

        if ($this->connection->fetchOne('SELECT 1 FROM account_bootstrap_evidence WHERE singleton = 1') !== false) {
            return BootstrapEligibility::COMMITTED;
        }

        // A legacy claim closes setup without moving or reclassifying the old invitation.
        $legacy = 'SELECT 1 FROM account_first_admin WHERE singleton = 1';
        $marked = 'SELECT 1 FROM account_activation_grant WHERE bootstrap = 1 LIMIT 1';
        if ($this->connection->fetchOne($legacy) !== false || $this->connection->fetchOne($marked) !== false) {
            return BootstrapEligibility::PENDING;
        }

        $occupied = $this->connection->fetchOne(
            'SELECT 1 FROM account_user u WHERE ? IN (u.role_id, u.additional_role_id)
             OR EXISTS (SELECT 1 FROM account_role r WHERE r.name = ? AND r.id IN (u.role_id, u.additional_role_id))
             LIMIT 1',
            [$this->superAdminRoleId->toString(), Role::SUPER_ADMIN_NAME]
        );

        return $occupied === false ? BootstrapEligibility::ELIGIBLE : BootstrapEligibility::OCCUPIED;
    }

    /**
     * @inheritDoc
     */
    public function add(BootstrapEvidence $evidence): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Bootstrap evidence requires the account transaction.');
        }

        PostgresAccountUnitOfWork::lockWriter($this->connection);
        $stored = $this->connection->insert('account_bootstrap_evidence', [
            'singleton'              => 1,
            'system_id'              => $evidence->systemId->toString(),
            'user_id'                => $evidence->userId->toString(),
            'activation_delivery_id' => $evidence->activationDeliveryId->toString(),
            'occurred_at'            => AccountRow::encodeTime($evidence->occurredAt)
        ]);
        if ($stored !== 1) {
            throw new LogicException('The mandatory bootstrap evidence was not stored.');
        }
    }
}
