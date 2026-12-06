<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use UnexpectedValueException;

/**
 * Class SqliteRefreshSessions
 *
 * Stores refresh authority and digest history together on the account connection.
 */
final readonly class SqliteRefreshSessions implements RefreshSessionRepository
{
    private const string READ_SESSION = 'SELECT session.*,
        (SELECT json_group_array(digest) FROM (SELECT digest FROM account_refresh_history
        WHERE session_id = session.id ORDER BY revision)) AS history FROM account_refresh_session session ';

    /**
     * Constructs SqliteRefreshSessions
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function getById(RefreshSessionId $id): ?RefreshSession
    {
        return $this->find(self::READ_SESSION.'WHERE session.id = ?', $id->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByCredential(RefreshCredential $refreshCredential): ?RefreshSession
    {
        return $this->find(
            self::READ_SESSION.'WHERE session.digest = ?',
            $refreshCredential->digest()
        );
    }

    /**
     * @inheritDoc
     */
    public function getByUsedCredential(RefreshCredential $refreshCredential): ?RefreshSession
    {
        return $this->find(
            self::READ_SESSION.'JOIN account_refresh_history used ON used.session_id = session.id
                WHERE used.digest = ?',
            $refreshCredential->digest()
        );
    }

    /**
     * @inheritDoc
     */
    public function getByUserId(UserId $userId, DateTimeImmutable $at, Pagination $pagination): ResultSet
    {
        $active = $this->getAllActiveByUserId($userId, $at);
        /** @var ArrayList<RefreshSession> $records */
        $records = ArrayList::of(RefreshSession::class);
        foreach (array_slice($active, $pagination->offset(), $pagination->limit()) as $record) {
            $records->add($record);
        }

        return ResultSet::strict($pagination->page(), $pagination->perPage(), count($active), $records);
    }

    /**
     * @inheritDoc
     */
    public function getAllActiveByUserId(UserId $userId, DateTimeImmutable $at): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::READ_SESSION.'WHERE session.user_id = ? AND session.revoked = 0
                ORDER BY session.created_at DESC, session.id',
            [$userId->toString()]
        );
        $active = [];
        foreach ($rows as $row) {
            $session = $this->hydrate($row);
            if ($session->isUsableAt($at)) {
                $active[] = $session;
            }
        }

        return $active;
    }

    /**
     * Adds a new session in the User authority replacement transaction
     */
    public function add(RefreshSession $session): void
    {
        $this->requireTransaction();
        if ($session->isRevoked() || $session->getRevision() !== 0) {
            throw new LogicException('Session insertion requires new authority.');
        }

        $this->connection->insert('account_refresh_session', $this->row($session));
    }

    /**
     * @inheritDoc
     */
    public function replace(RefreshSession $expected, RefreshSession $replacement): bool
    {
        $this->requireTransaction();
        $before = $this->row($expected);
        $after = $this->row($replacement);
        if (!$this->validSuccessor($expected, $replacement)) {
            return false;
        }

        $changed = $this->connection->update('account_refresh_session', $after, $before);
        if ($changed !== 1) {
            return false;
        }

        if ($after['digest'] !== $before['digest']) {
            $this->connection->insert('account_refresh_history', [
                'session_id' => $after['id'],
                'revision'   => $after['revision'],
                'digest'     => $before['digest']
            ]);
        }

        return true;
    }

    /**
     * Tests whether rotation or revocation preserves the session family
     */
    private function validSuccessor(RefreshSession $expected, RefreshSession $replacement): bool
    {
        if (
            $expected->isRevoked()
            || $replacement->getRevision() !== $expected->getRevision() + 1
            || !$expected->getId()->equals($replacement->getId())
            || !$expected->getUserId()->equals($replacement->getUserId())
            || $expected->getCreatedAt() != $replacement->getCreatedAt()
            || $expected->getAbsoluteExpiresAt() != $replacement->getAbsoluteExpiresAt()
            || $expected->getAuthenticationVersion() !== $replacement->getAuthenticationVersion()
            || $expected->isRemembered() !== $replacement->isRemembered()
        ) {
            return false;
        }

        if ($replacement->isRevoked()) {
            return $replacement->getLastActivityAt() == $expected->getLastActivityAt()
                && $replacement->getIdleExpiresAt() == $expected->getIdleExpiresAt()
                && $replacement->getCredentialDigest() === $expected->getCredentialDigest();
        }

        return $replacement->getCredentialDigest() !== $expected->getCredentialDigest()
            && $expected->isUsableAt($replacement->getLastActivityAt())
            && $replacement->getLastActivityAt() >= $expected->getLastActivityAt();
    }

    /**
     * Loads a single persisted session by an exact indexed identity
     */
    private function find(string $sql, string $key): ?RefreshSession
    {
        $row = $this->connection->fetchAssociative($sql, [$key]);

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Restores the persisted session with only one-way credential history
     *
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): RefreshSession
    {
        $encoded = $row['history'] ?? null;
        if (!is_string($encoded)) {
            throw new UnexpectedValueException('Invalid persisted session history.');
        }

        $history = json_decode($encoded, true, 2, JSON_THROW_ON_ERROR);
        if (!is_array($history) || !array_is_list($history)) {
            throw new UnexpectedValueException('Invalid persisted session history.');
        }

        foreach ($history as $digest) {
            if (!is_string($digest)) {
                throw new UnexpectedValueException('Invalid persisted session digest.');
            }
        }

        return StoredRefreshSession::hydrate($row, $history);
    }

    /**
     * Returns the current credential-free persistence fields
     *
     * @return array{id: string, user_id: string, digest: string, created_at: string, last_activity_at: string,
     *     idle_expires_at: string, absolute_expires_at: string, authentication_version: int, remembered: int,
     *     revision: int, revoked: int}
     */
    private function row(RefreshSession $session): array
    {
        $format = 'Y-m-d\TH:i:s.uP';

        return [
            'id'                     => $session->getId()->toString(),
            'user_id'                => $session->getUserId()->toString(),
            'digest'                 => $session->getCredentialDigest(),
            'created_at'             => $session->getCreatedAt()->format($format),
            'last_activity_at'       => $session->getLastActivityAt()->format($format),
            'idle_expires_at'        => $session->getIdleExpiresAt()->format($format),
            'absolute_expires_at'    => $session->getAbsoluteExpiresAt()->format($format),
            'authentication_version' => $session->getAuthenticationVersion(),
            'remembered'             => (int) $session->isRemembered(),
            'revision'               => $session->getRevision(),
            'revoked'                => (int) $session->isRevoked()
        ];
    }

    /**
     * Rejects writes outside the package owner’s transaction
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Account session writes require a transaction.');
        }
    }
}
