<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Exception\ActivationDeliveryNotRetryableException;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Exception\ActivationGrantException;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\DueCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Exception\CredentialDeliveryTransitionException;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\ExpiredCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use InvalidArgumentException;
use LogicException;

/**
 * Class PostgresActivationGrants
 *
 * Retains complete activation authority and delivery state on the account connection.
 */
final readonly class PostgresActivationGrants implements ActivationGrantRepository
{
    private const string LATEST = 'SELECT grant_state.* FROM account_activation_grant grant_state
        WHERE grant_state.sequence = (SELECT MAX(sequence) FROM account_activation_grant
        WHERE user_id = grant_state.user_id)';

    /**
     * Constructs PostgresActivationGrants
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function findDue(DateTimeImmutable $at, int $limit): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('The due work limit must be positive.');
        }

        $work = [];
        $now = AccountRow::encodeTime($at);
        $rows = $this->connection->iterateAssociative(
            self::LATEST.' AND ciphertext IS NOT NULL AND expires_at > ?
                AND ((status IN (\'pending\', \'retry_pending\') AND due_at <= ?)
                    OR (status = \'claimed\' AND lease_until <= ?))
                ORDER BY CASE WHEN status = \'claimed\' THEN lease_until ELSE due_at END, delivery_id LIMIT '.$limit,
            [$now, $now, $now]
        );
        foreach ($rows as $row) {
            $grant = StoredActivationGrant::hydrate(new AccountRow($row));
            $delivery = $grant->getDelivery();
            $work[] = new DueCredentialDelivery(
                'activation',
                $delivery->getId(),
                $grant->getUserId(),
                $delivery->getNextAttemptAt(),
                $grant->getRevision(),
                $delivery->getStatus()
            );
        }

        return $work;
    }

    /**
     * @inheritDoc
     */
    public function findExpired(DateTimeImmutable $at, int $limit): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('The expired work limit must be between 1 and 100.');
        }

        $work = [];
        $rows = $this->connection->iterateAssociative(
            self::LATEST.' AND ciphertext IS NOT NULL AND expires_at <= ?
                AND consumed_at IS NULL AND revoked_at IS NULL
                AND status IN (\'pending\', \'retry_pending\', \'claimed\')
                ORDER BY expires_at, delivery_id LIMIT '.$limit,
            [AccountRow::encodeTime($at)]
        );
        foreach ($rows as $row) {
            $grant = StoredActivationGrant::hydrate(new AccountRow($row));
            $work[] = new ExpiredCredentialDelivery(
                'activation',
                $grant->getDelivery()->getId(),
                $grant->getUserId(),
                null,
                $grant->getExpiresAt(),
                $grant->getRevision(),
                $grant->getDelivery()->getStatus()
            );
        }

        return $work;
    }

    /**
     * @inheritDoc
     */
    public function getById(ActivationGrantId $activationGrantId): ?ActivationGrant
    {
        return $this->find('id = ?', $activationGrantId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByDeliveryId(ActivationDeliveryId $activationDeliveryId): ?ActivationGrant
    {
        return $this->find('delivery_id = ?', $activationDeliveryId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getLatestByUserId(UserId $userId): ?ActivationGrant
    {
        return $this->find('user_id = ? ORDER BY sequence DESC LIMIT 1', $userId->toString());
    }

    /**
     * @inheritDoc
     */
    public function add(ActivationGrant $activationGrant): bool
    {
        $this->requireTransaction();
        if ($this->getLatestByUserId($activationGrant->getUserId()) !== null || !$this->canInsert($activationGrant)) {
            return false;
        }

        $this->connection->insert('account_activation_grant', StoredActivationGrant::row($activationGrant));

        return true;
    }

    /**
     * @inheritDoc
     */
    public function replace(ActivationGrant $predecessor, ActivationGrant $replacement): bool
    {
        return $this->replaceCurrent($predecessor, $replacement, false);
    }

    /**
     * @inheritDoc
     */
    public function replaceWithSuccessor(
        ActivationGrant $predecessor,
        ActivationGrant $terminalPredecessor,
        ActivationGrant $successor
    ): bool {
        $this->requireTransaction();
        if (
            !$predecessor->getUserId()->equals($successor->getUserId())
            || $predecessor->isBootstrap() !== $successor->isBootstrap()
            || !$this->isTerminal($terminalPredecessor)
            || !$this->canInsert($successor)
            || !$this->replaceCurrent($predecessor, $terminalPredecessor, $predecessor->isBootstrap())
        ) {
            return false;
        }

        $this->connection->insert('account_activation_grant', StoredActivationGrant::row($successor));

        return true;
    }

    /**
     * @inheritDoc
     */
    public function addSuccessor(ActivationGrant $successor): bool
    {
        $this->requireTransaction();
        $latest = $this->getLatestByUserId($successor->getUserId());
        if (
            $latest === null || $latest->isBootstrap() || $successor->isBootstrap()
            || !$this->isTerminal($latest) || !$this->canInsert($successor)
        ) {
            return false;
        }

        $this->connection->insert('account_activation_grant', StoredActivationGrant::row($successor));

        return true;
    }

    /**
     * Replaces exact current state, optionally requiring live bootstrap authority at the write
     */
    private function replaceCurrent(ActivationGrant $predecessor, ActivationGrant $replacement, bool $checkExpiry): bool
    {
        $this->requireTransaction();
        $stored = $this->getLatestByUserId($predecessor->getUserId());
        if (
            $stored === null
            || StoredActivationGrant::row($stored) !== StoredActivationGrant::row($predecessor)
            || !$this->validTransition($stored, $replacement)
        ) {
            return false;
        }

        $identity = $stored->getId()->toString();
        $row = StoredActivationGrant::row($replacement);
        if (!$checkExpiry) {
            return $this->connection->update('account_activation_grant', $row, ['id' => $identity]) === 1;
        }

        // Wait for the row before checking wall-clock time at the update, not at transaction start.
        $locked = $this->connection->fetchOne(
            'SELECT 1 FROM account_activation_grant WHERE id = ? FOR UPDATE',
            [$identity]
        );
        if ($locked !== 1) {
            return false;
        }

        $update = $this->connection->createQueryBuilder()->update('account_activation_grant')
            ->where('id = :identity AND expires_at::timestamptz > clock_timestamp()')
            ->setParameter('identity', $identity);
        foreach ($row as $column => $value) {
            $update->set($column, $update->createNamedParameter($value));
        }

        return $update->executeStatement() === 1;
    }

    /**
     * Loads a stored generation using a repository-owned predicate
     */
    private function find(string $predicate, string $identity): ?ActivationGrant
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM account_activation_grant WHERE '.$predicate, [
            $identity
        ]);

        return $row === false ? null : StoredActivationGrant::hydrate(new AccountRow($row));
    }

    /**
     * Checks pristine authority and unused identities under the write fence
     */
    private function canInsert(ActivationGrant $grant): bool
    {
        return $grant->isIssued() && $grant->getRevision() === 0
            && preg_match('/\A[0-9a-f]{64}\z/', $grant->getCredentialHash()) === 1
            && $grant->getDelivery()->isPristine()
            && $grant->ownsDelivery($grant->getDelivery()->getId(), $grant->getUserId())
            && $this->connection->fetchOne(
                'SELECT 1 FROM account_activation_grant WHERE id = ? OR delivery_id = ? OR digest = ? LIMIT 1',
                [$grant->getId()->toString(), $grant->getDelivery()->getId()->toString(), $grant->getCredentialHash()]
            ) === false;
    }

    /**
     * Checks whether a generation has no remaining authority or deliverable credential
     */
    private function isTerminal(ActivationGrant $grant): bool
    {
        return !$grant->isIssued() && !$grant->getDelivery()->hasRecoverableMaterial();
    }

    /**
     * Validates replacement by deriving the exact next state through the package aggregate
     */
    private function validTransition(ActivationGrant $stored, ActivationGrant $replacement): bool
    {
        if (
            $replacement->getRevision() !== $stored->getRevision() + 1
            || !$replacement->ownsDelivery($stored->getDelivery()->getId(), $stored->getUserId())
        ) {
            return false;
        }

        try {
            $derived = $this->deriveSuccessor($stored, $replacement);
        } catch (
            ActivationGrantException | ActivationDeliveryNotRetryableException | CredentialDeliveryTransitionException
        ) {
            return false;
        }

        return $derived !== null && StoredActivationGrant::row($derived) === StoredActivationGrant::row($replacement);
    }

    /**
     * Resolves proposed transition evidence through the corresponding package operation
     */
    private function deriveSuccessor(ActivationGrant $stored, ActivationGrant $replacement): ?ActivationGrant
    {
        if ($stored->isIssued() && ($consumedAt = $replacement->getConsumedAt()) !== null) {
            return $stored->consume($consumedAt);
        }

        if ($stored->isIssued() && ($revokedAt = $replacement->getRevokedAt()) !== null) {
            return $stored->revoke($revokedAt);
        }

        $work = $replacement->getDelivery();
        if (
            ($token = $work->getClaimToken()) !== null && ($claimedAt = $work->getClaimedAt()) !== null
            && ($leaseUntil = $work->getLeaseUntil()) !== null
        ) {
            return $stored->claimDelivery($token, $claimedAt, $leaseUntil);
        }

        return $this->deriveOutcome($stored, $replacement);
    }

    /**
     * Resolves delivery outcome or retry from the authoritative claim
     */
    private function deriveOutcome(ActivationGrant $stored, ActivationGrant $replacement): ?ActivationGrant
    {
        $work = $replacement->getDelivery();
        if ($work->getStatus() === CredentialDeliveryStatus::PENDING) {
            return $stored->requestDeliveryRetry();
        }

        $at = $work->getLastOutcomeAt();
        $prior = $stored->getDelivery();
        if (
            $work->getStatus() === CredentialDeliveryStatus::EXPIRED
            && $at == $prior->getLastOutcomeAt()
            && $work->getLastFailure() === $prior->getLastFailure()
        ) {
            // The package checks the expiry time before proposing the transition. Direct expiry preserves
            // the prior outcome and produces the same row at or after the boundary.
            return $stored->expireDeliveryAt($stored->getExpiresAt());
        }

        if ($at === null) {
            return null;
        }

        $claim = $prior->getClaimToken();
        if ($claim === null) {
            return null;
        }

        $failure = $work->getLastFailure();

        return match ($failure) {
            null => $stored->confirmDelivery($claim, $at),
            CredentialDeliveryFailure::PERMANENT_PROVIDER => $stored->failDeliveryPermanently($claim, $at),
            default => $stored->failDelivery($claim, $at, $failure)
        };
    }

    /**
     * Rejects writes outside the shared unit of work
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('An account transaction is required.');
        }
    }
}
