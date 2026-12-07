<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\DueCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Exception\CredentialDeliveryTransitionException;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\ExpiredCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Exception\PasswordResetGrantException;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use InvalidArgumentException;
use LogicException;

/**
 * Class PostgresPasswordResetGrants
 */
final readonly class PostgresPasswordResetGrants implements PasswordResetGrantRepository
{
    private const string WORK = 'SELECT g.* FROM account_password_reset g JOIN account_user u ON u.id = g.user_id
        WHERE g.sequence = (SELECT MAX(sequence) FROM account_password_reset WHERE user_id = g.user_id)
        AND g.consumed_at IS NULL AND g.revoked_at IS NULL AND g.ciphertext IS NOT NULL
        AND u.state = \'active\' AND u.canonical_email = lower(g.email)
        AND u.authentication_version = g.authentication_version
        AND u.canonical_email_revision = g.canonical_email_revision';

    /**
     * Constructs PostgresPasswordResetGrants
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

        $now = AccountRow::encodeTime($at);
        $work = [];
        foreach (
            $this->connection->iterateAssociative(
                self::WORK.' AND g.expires_at > ?
                AND ((g.status IN (\'pending\', \'retry_pending\') AND g.due_at <= ?)
                    OR (g.status = \'claimed\' AND g.lease_until <= ?))
                ORDER BY CASE WHEN g.status = \'claimed\' THEN g.lease_until ELSE g.due_at END, g.delivery_id
                LIMIT '.$limit,
                [$now, $now, $now]
            ) as $row
        ) {
            $grant = StoredPasswordResetGrant::hydrate(new AccountRow($row));
            $delivery = $grant->getDelivery();
            $work[] = new DueCredentialDelivery(
                'password_reset',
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
        foreach (
            $this->connection->iterateAssociative(
                self::WORK.' AND g.expires_at <= ? AND g.status IN (\'pending\', \'retry_pending\', \'claimed\')
                ORDER BY g.expires_at, g.delivery_id LIMIT '.$limit,
                [AccountRow::encodeTime($at)]
            ) as $row
        ) {
            $grant = StoredPasswordResetGrant::hydrate(new AccountRow($row));
            $work[] = new ExpiredCredentialDelivery(
                'password_reset',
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
    public function getById(PasswordResetGrantId $passwordResetGrantId): ?PasswordResetGrant
    {
        return $this->find('id = ?', $passwordResetGrantId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByDeliveryId(PasswordResetDeliveryId $passwordResetDeliveryId): ?PasswordResetGrant
    {
        return $this->find('delivery_id = ?', $passwordResetDeliveryId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getLatestByUserId(UserId $userId): ?PasswordResetGrant
    {
        return $this->find('user_id = ? ORDER BY sequence DESC LIMIT 1', $userId->toString());
    }

    /**
     * @inheritDoc
     */
    public function add(PasswordResetGrant $passwordResetGrant): bool
    {
        $this->requireTransaction();

        return $this->getLatestByUserId($passwordResetGrant->getUserId()) === null
            && $this->canInsert($passwordResetGrant) && $this->insert($passwordResetGrant);
    }

    /**
     * @inheritDoc
     */
    public function appendAfterTerminal(PasswordResetGrant $terminalPredecessor, PasswordResetGrant $successor): bool
    {
        $this->requireTransaction();

        return $terminalPredecessor->getUserId()->equals($successor->getUserId()) && !$terminalPredecessor->isIssued()
            && !$terminalPredecessor->getDelivery()->hasRecoverableMaterial()
            && $this->matches($this->getLatestByUserId($terminalPredecessor->getUserId()), $terminalPredecessor)
            && $this->canInsert($successor) && $this->insert($successor);
    }

    /**
     * @inheritDoc
     */
    public function replace(PasswordResetGrant $predecessor, PasswordResetGrant $replacement): bool
    {
        $this->requireTransaction();
        $stored = $this->getLatestByUserId($predecessor->getUserId());
        if (
            $stored === null || !$this->matches($stored, $predecessor)
            || $replacement->getRevision() !== $stored->getRevision() + 1
        ) {
            return false;
        }

        try {
            $next = $this->derived($stored, $replacement);
        } catch (PasswordResetGrantException | CredentialDeliveryTransitionException) {
            return false;
        }

        return $this->matches($next, $replacement) && $this->connection->update(
            'account_password_reset',
            StoredPasswordResetGrant::row($replacement),
            ['id' => $stored->getId()->toString()]
        ) === 1;
    }

    /**
     * @inheritDoc
     */
    public function replaceWithSuccessor(
        PasswordResetGrant $predecessor,
        PasswordResetGrant $terminalPredecessor,
        PasswordResetGrant $successor
    ): bool {
        $this->requireTransaction();
        if (
            !$predecessor->getUserId()->equals($successor->getUserId()) || $terminalPredecessor->isIssued()
            || $terminalPredecessor->getDelivery()->hasRecoverableMaterial() || !$this->canInsert($successor)
        ) {
            return false;
        }

        return $this->connection->transactional(function () use ($predecessor, $terminalPredecessor, $successor): bool {
            if (!$this->replace($predecessor, $terminalPredecessor)) {
                return false;
            }

            if (!$this->insert($successor)) {
                throw new LogicException('Password-reset successor was not inserted.');
            }

            return true;
        });
    }

    /**
     * Derives a proposed transition from the stored aggregate, never a caller-supplied predecessor
     */
    private function derived(PasswordResetGrant $stored, PasswordResetGrant $after): ?PasswordResetGrant
    {
        if ($stored->isIssued() && ($at = $after->getRevokedAt()) !== null) {
            return $stored->revoke($at);
        }

        $old = $stored->getDelivery();
        $new = $after->getDelivery();
        if (
            $new->getStatus() === CredentialDeliveryStatus::EXPIRED
            && $new->getLastOutcomeAt() == $old->getLastOutcomeAt()
            && $new->getLastFailure() === $old->getLastFailure()
        ) {
            return $stored->expireDeliveryAt($stored->getExpiresAt());
        }

        $invalidated = $stored->invalidateDelivery();
        if ($this->matches($invalidated, $after)) {
            return $invalidated;
        }

        if (!$stored->isIssued() || !$this->hasAuthority($stored)) {
            return null;
        }

        if (($at = $after->getConsumedAt()) !== null) {
            return $stored->consume($at);
        }

        if (
            ($token = $new->getClaimToken()) !== null && ($claim = $new->getClaimedAt()) !== null
            && ($lease = $new->getLeaseUntil()) !== null
        ) {
            return $stored->claimDelivery($token, $claim, $lease);
        }

        if ($new->getStatus() === CredentialDeliveryStatus::PENDING) {
            return $stored->requestDeliveryRetry();
        }

        $token = $old->getClaimToken();
        $at = $new->getLastOutcomeAt();
        if ($token === null || $at === null) {
            return null;
        }

        return match ($failure = $new->getLastFailure()) {
            null => $stored->confirmDelivery($token, $at),
            CredentialDeliveryFailure::PERMANENT_PROVIDER => $stored->failDeliveryPermanently($token, $at),
            default => $stored->failDelivery($token, $at, $failure)
        };
    }

    /**
     * Loads one stored generation
     */
    private function find(string $predicate, string $id): ?PasswordResetGrant
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM account_password_reset WHERE '.$predicate, [$id]);

        return $row === false ? null : StoredPasswordResetGrant::hydrate(new AccountRow($row));
    }

    /**
     * Checks the complete serialized state of two generations
     */
    private function matches(?PasswordResetGrant $stored, PasswordResetGrant $expected): bool
    {
        return $stored !== null && StoredPasswordResetGrant::row($stored) === StoredPasswordResetGrant::row($expected);
    }

    /**
     * Checks the current account under the shared write fence
     */
    private function hasAuthority(PasswordResetGrant $grant): bool
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM account_user WHERE id = ?', [
            $grant->getUserId()->toString()
        ]);

        return $row !== false && $grant->isAuthorizedBy(StoredUser::hydrate($row));
    }

    /**
     * Requires pristine, unused authority for the current account
     */
    private function canInsert(PasswordResetGrant $grant): bool
    {
        return $grant->isIssued() && $grant->getRevision() === 0 && $grant->getDelivery()->isPristine()
            && $this->hasAuthority($grant) && $this->connection->fetchOne(
                'SELECT 1 FROM account_password_reset WHERE id = ? OR delivery_id = ? OR digest = ? LIMIT 1',
                [$grant->getId()->toString(), $grant->getDelivery()->getId()->toString(), $grant->getCredentialHash()]
            ) === false;
    }

    /**
     * Persists a qualified new generation
     */
    private function insert(PasswordResetGrant $grant): bool
    {
        return $this->connection->insert('account_password_reset', StoredPasswordResetGrant::row($grant)) === 1;
    }

    /**
     * Requires the enclosing account writer transaction
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Password-reset writes require the account transaction.');
        }
    }
}
