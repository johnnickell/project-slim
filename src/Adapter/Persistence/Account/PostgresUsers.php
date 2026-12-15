<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetRevocationService;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;

/**
 * Class PostgresUsers
 *
 * Implements the User authority needed for first access and directory reads
 */
final readonly class PostgresUsers implements UserRepository
{
    /**
     * Constructs PostgresUsers
     */
    public function __construct(
        private Connection $connection,
        private PostgresFirstAdminRole $roles,
        private PostgresRefreshSessions $sessions,
        private ?PostgresPasswordResetGrants $resetGrants = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getById(UserId $id): ?User
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM account_user WHERE id = ?', [$id->toString()]);

        return $row === false ? null : StoredUser::hydrate($row);
    }

    /**
     * @inheritDoc
     */
    public function getByEmail(EmailAddress $email): ?User
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM account_user WHERE canonical_email = ?',
            [$email->canonical()]
        );

        return $row === false ? null : StoredUser::hydrate($row);
    }

    /**
     * @inheritDoc
     */
    public function hasRoleAssignment(RoleId $roleId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM account_user WHERE role_id = ? LIMIT 1',
            [$roleId->toString()]
        ) !== false;
    }

    /**
     * @inheritDoc
     */
    public function addWithRoleAssignments(User $user, array $expectedRoles): bool
    {
        $this->requireTransaction();
        $role = $expectedRoles[0] ?? null;
        $roleId = $user->getRoleIds()[0] ?? null;
        if (
            count($expectedRoles) !== 1 || count($user->getRoleIds()) !== 1
            || !$role instanceof Role || !$roleId instanceof RoleId
            || !$roleId->equals($role->getId())
        ) {
            return false;
        }

        $current = $this->roles->getById($roleId);
        if ($current === null || !$current->hasSameState($role)) {
            return false;
        }

        $this->add($user);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function add(User $user): void
    {
        $this->requireTransaction();
        if ($this->getByEmail($user->getEmail()) !== null) {
            throw new DuplicateEmailException('The canonical email is already claimed.');
        }

        $roleId = $user->getRoleIds()[0] ?? null;
        if (
            !$roleId instanceof RoleId || $this->roles->getById($roleId) === null
            || $user->getState() !== UserState::PENDING_ACTIVATION || $user->getPasswordHash() !== null
            || $user->getAuthenticationVersion() !== 1 || $user->getAuthenticationAuthorityRevision() !== 0
        ) {
            throw new LogicException('First access requires a new pending User with the managed Role.');
        }

        $this->connection->insert('account_user', $this->row($user));
    }

    /**
     * @inheritDoc
     */
    public function replaceAuthenticationAuthorityAndAddRefreshSession(
        User $expected,
        User $replacement,
        RefreshSession $refreshSession
    ): bool {
        $this->requireTransaction();
        if (
            !$refreshSession->getUserId()->equals($replacement->getId())
            || $refreshSession->getAuthenticationVersion() !== $replacement->getAuthenticationVersion()
            || $refreshSession->getRevision() !== 0 || $refreshSession->isRevoked()
        ) {
            return false;
        }

        // The enclosing transaction owns the writer fence. The savepoint also protects the coupled write
        // if a caller catches a session insertion failure inside that transaction.
        return $this->connection->transactional(function () use ($expected, $replacement, $refreshSession): bool {
            $current = $this->getById($expected->getId());
            $hash = $replacement->getPasswordHash();
            if ($current === null || !$hash instanceof PasswordHash || $this->row($current) !== $this->row($expected)) {
                return false;
            }

            $successor = clone $current;
            if ($current->getState() === UserState::PENDING_ACTIVATION) {
                $successor->activate($hash, $replacement->getUpdatedAt());
            } elseif ($current->getState() === UserState::ACTIVE) {
                $rehash = $hash->toString() !== $current->getPasswordHash()?->toString()
                    || $replacement->getUpdatedAt() != $current->getUpdatedAt();
                $successor->recordSuccessfulLogin($replacement->getUpdatedAt(), $rehash ? $hash : null);
            } else {
                return false;
            }

            $after = $this->row($replacement);
            if ($after !== $this->row($successor)) {
                return false;
            }

            $this->connection->update('account_user', $after, ['id' => $expected->getId()->toString()]);
            $this->sessions->add($refreshSession);

            return true;
        });
    }

    /**
     * @inheritDoc
     */
    public function validateRoleAssignmentReference(RoleId $roleId): bool
    {
        $this->requireTransaction();

        return $this->roles->getById($roleId) !== null;
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        $sort = array_key_first($pagination->orderings()) ?? 'Created';
        $column = match ($sort) {
            'ID' => 'id COLLATE "C"',
            'Created' => 'created_at COLLATE "C"',
            default => throw new LogicException('Unsupported User directory sort.')
        };
        $direction = ($pagination->orderings()[$sort] ?? Pagination::ASC) === Pagination::DESC ? 'DESC' : 'ASC';
        $order = "$column $direction, id COLLATE \"C\" ASC";
        $rows = $this->connection->fetchAllAssociative(
            "SELECT totals.total, page.* FROM (SELECT COUNT(*) AS total FROM account_user) totals
             LEFT JOIN (SELECT * FROM account_user ORDER BY $order LIMIT ? OFFSET ?) page ON TRUE ORDER BY $order",
            [$pagination->limit(), $pagination->offset()]
        );
        /** @var ArrayList<User> $users */
        $users = ArrayList::of(User::class);
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $users->add(StoredUser::hydrate($row));
            }
        }

        $total = new AccountRow($rows[0])->number('total');

        return ResultSet::strict($pagination->page(), $pagination->perPage(), $total, $users);
    }

    /**
     * @inheritDoc
     */
    public function validateRecoveryAuthority(User $expected): bool
    {
        $this->requireTransaction();
        $current = $this->getById($expected->getId());

        return $current !== null && $current->getState() === UserState::ACTIVE
            && $this->row($current) === $this->row($expected);
    }

    /**
     * @inheritDoc
     */
    public function replaceAuthenticationAuthority(User $expected, User $replacement): bool
    {
        if (!$this->validateRecoveryAuthority($expected) || ($hash = $replacement->getPasswordHash()) === null) {
            return false;
        }

        // Both password operations use the same persistence transition; their distinct events belong to the package.
        $successor = clone $expected;
        $successor->changePassword($hash, $replacement->getUpdatedAt());
        $after = $this->row($replacement);
        if ($after !== $this->row($successor)) {
            return false;
        }

        return $this->connection->transactional(function () use ($expected, $replacement, $after): bool {
            if ($this->connection->update('account_user', $after, ['id' => $expected->getId()->toString()]) !== 1) {
                return false;
            }

            $grants = $this->resetGrants ?? new PostgresPasswordResetGrants($this->connection);
            new PasswordResetRevocationService($grants)->revokeFor($expected->getId(), $replacement->getUpdatedAt());

            return true;
        });
    }

    /**
     * @inheritDoc
     */
    public function replaceRoleAssignments(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replaceEmailChangeReservation(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replaceEmailChangeConfirmation(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replacePendingInvitationEmail(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replacePendingRegistration(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * @inheritDoc
     */
    public function replaceLifecycleState(User $expected, User $replacement): bool
    {
        throw self::outsideScope();
    }

    /**
     * Rejects unsupported write paths instead of treating them as successful no-ops
     */
    private static function outsideScope(): LogicException
    {
        return new LogicException('This User repository is scoped to first access.');
    }

    /**
     * Encodes all supported User state without discarding a reservation or additional Roles
     *
     * @return array<string, int|string|null>
     */
    private function row(User $user): array
    {
        $roles = $user->getRoleIds();
        if (
            count($roles) !== 1 || $user->getPendingEmailChange() !== null
            || $user->getEmailChangeReservationRevision() !== 0
        ) {
            throw self::outsideScope();
        }

        return [
            'id'                       => $user->getId()->toString(),
            'email'                    => $user->getEmail()->toString(),
            'canonical_email'          => $user->getEmail()->canonical(),
            'state'                    => $user->getState()->value,
            'created_at'               => AccountRow::encodeTime($user->getCreatedAt()),
            'updated_at'               => AccountRow::encodeTime($user->getUpdatedAt()),
            'password_hash'            => $user->getPasswordHash()?->toString(),
            'authentication_version'   => $user->getAuthenticationVersion(),
            'authentication_revision'  => $user->getAuthenticationAuthorityRevision(),
            'assignment_revision'      => $user->getAuthorizationAssignmentRevision(),
            'canonical_email_revision' => $user->getCanonicalEmailRevision(),
            'role_id'                  => $roles[0]->toString()
        ];
    }

    /**
     * Requires the enclosing account transaction for User writers
     */
    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('User authority writes require the account transaction.');
        }
    }
}
