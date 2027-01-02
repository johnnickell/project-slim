<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\AccountPrincipal;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Auth\Exception\TokenException;
use Fight\Common\Application\Auth\Security\TokenDecoder;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Domain\Exception\DomainException;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * Class CurrentAccountPrincipal
 *
 * Resolves the first-access profile's live User, session and managed Role from one snapshot.
 */
final readonly class CurrentAccountPrincipal
{
    /**
     * Constructs CurrentAccountPrincipal
     */
    public function __construct(
        private TokenDecoder $decoder,
        private Clock $clock,
        private Connection $connection,
        private PostgresUsers $users,
        private PostgresRefreshSessions $sessions,
        private PostgresRoleRepository $roles
    ) {
    }

    /**
     * Returns only public principal fields after checking the signed access claims against current authority
     *
     * @return array{user_id: string, email: string, roles: list<string>, permissions: list<string>}
     */
    public function read(#[SensitiveParameter] string $access): array
    {
        return $this->resolve($access)->view();
    }

    /**
     * Resolves identity, live session and current permissions in one persisted snapshot
     */
    public function resolve(#[SensitiveParameter] string $access): AccountPrincipal
    {
        $now = $this->clock->now();
        try {
            $claims = $this->decoder->decode($access);
            $version = $claims['auth_version'] ?? null;
            $issued = $claims['iat'] ?? null;
            $expires = $claims['exp'] ?? null;
            if (
                ($claims['type'] ?? null) !== 'access' || !is_int($version) || $version < 1
                || !$issued instanceof DateTimeImmutable || !$expires instanceof DateTimeImmutable
                || $issued->getTimestamp() > $now->getTimestamp() || $expires <= $now
                || $expires->getTimestamp() - $issued->getTimestamp() !== 900
                || !is_string($claims['sub'] ?? null) || !is_string($claims['sid'] ?? null)
            ) {
                throw new AuthenticationRequired();
            }

            $userId = UserId::fromString($claims['sub']);
            $sessionId = RefreshSessionId::fromString($claims['sid']);
        } catch (TokenException | DomainException) {
            throw new AuthenticationRequired();
        }

        $outsideWriter = !$this->connection->isTransactionActive();

        return $this->connection->transactional(function () use (
            $userId,
            $sessionId,
            $version,
            $now,
            $outsideWriter
        ): AccountPrincipal {
            if ($outsideWriter) {
                $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            $user = $this->users->getById($userId);
            $session = $this->sessions->getById($sessionId);
            if (
                $user === null || $session === null || !$session->getUserId()->equals($userId)
                || $user->getState() !== UserState::ACTIVE || $user->getAuthenticationVersion() !== $version
                || $session->getAuthenticationVersion() !== $version || !$session->isUsableAt($now)
            ) {
                throw new AuthenticationRequired();
            }

            $roleNames = [];
            foreach ($user->getRoleIds() as $roleId) {
                $role = $this->roles->getById($roleId);
                if ($role === null) {
                    throw new UnexpectedValueException('Persisted principal Role is missing.');
                }

                $roleNames[] = $role->getName()->toString();
            }

            return new AccountPrincipal($userId, $sessionId, [
                'user_id'     => $user->getId()->toString(),
                'email'       => $user->getEmail()->canonical(),
                'roles'       => $roleNames,
                'permissions' => array_values(array_filter($this->connection->fetchFirstColumn(
                    'SELECT permission FROM account_owned_session_permission WHERE user_id = ?
                     UNION SELECT permission FROM account_catalog_read_grant WHERE user_id = ?
                     UNION SELECT permission FROM account_role_write_grant WHERE user_id = ?
                     UNION SELECT \'INVITE_USERS\' FROM account_invitation_grant WHERE user_id = ? ORDER BY permission',
                    array_fill(0, 4, $userId->toString())
                ), is_string(...)))
            ]);
        });
    }
}
