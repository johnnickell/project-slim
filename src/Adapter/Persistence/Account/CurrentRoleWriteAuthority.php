<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Application\Account\AccountPrincipal;
use Closure;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use LogicException;
use SensitiveParameter;

/**
 * Class CurrentRoleWriteAuthority
 *
 * Rechecks exact Role write authority inside the package transaction before a Role is read or changed.
 */
final class CurrentRoleWriteAuthority
{
    /** @var (Closure(): void)|null */
    private ?Closure $check = null;
    private bool $dispatching = false;

    /**
     * Constructs CurrentRoleWriteAuthority
     *
     * @phpstan-param Closure(string): AccountPrincipal $resolvePrincipal
     */
    public function __construct(
        private readonly Closure $resolvePrincipal,
        private readonly Connection $connection,
        private readonly CommandBus $commandBus,
        private readonly RoleRepository $roleRepository
    ) {
    }

    /**
     * Dispatches one synchronous command with fresh write admission
     *
     * @phpstan-return ($command is GrantPermissionToCustomRole|RevokePermissionFromCustomRole ? RoleRevision : null)
     */
    public function dispatch(
        CreateCustomRole | RenameCustomRole | RemoveCustomRole | GrantPermissionToCustomRole |
        RevokePermissionFromCustomRole $command,
        #[SensitiveParameter] string $bearer
    ): ?RoleRevision {
        if ($this->dispatching) {
            throw new LogicException('Role write admission cannot be nested.');
        }

        $grant = match (true) {
            $command instanceof CreateCustomRole => 'CREATE_ROLES',
            $command instanceof RenameCustomRole => 'UPDATE_ROLES',
            $command instanceof RemoveCustomRole => 'DELETE_ROLES',
            default => 'MANAGE_ROLE_PERMISSIONS'
        };
        $membership = $command instanceof GrantPermissionToCustomRole
            || $command instanceof RevokePermissionFromCustomRole;
        $changesMembership = null;
        $this->check = function () use ($command, $bearer, $grant, $membership, &$changesMembership): void {
            // A concurrent grant withdrawal must either precede this admission or wait for its write.
            $admitted = ($this->resolvePrincipal)($bearer);
            if (!$admitted->userId->equals($command->getActorId())) {
                throw new AuthenticationRequired();
            }

            $hasGrant = $this->connection->fetchOne(
                'SELECT 1 FROM account_role_write_grant WHERE user_id = ? AND permission = ? FOR SHARE',
                [$admitted->userId->toString(), $grant]
            );
            if ($hasGrant === false) {
                throw new PermissionDenied();
            }

            if ($membership) {
                $role = $this->roleRepository->getById($command->getRoleId()) ?? throw new ResourceNotFound();
                if (!$role->getRevision()->equals($command->getExpectedRevision())) {
                    throw new StateConflict();
                }
                $held = $role->hasPermission($command->getPermissionId());
                $changesMembership = ($command instanceof GrantPermissionToCustomRole) !== $held;
            }
        };

        $this->dispatching = true;
        try {
            $this->commandBus->execute($command);
        } catch (PreconditionFailed | RuleViolation) {
            throw new StateConflict();
        } finally {
            $this->check = null;
            $this->dispatching = false;
        }

        if (!$membership) {
            return null;
        }
        if ($changesMembership === null) {
            throw new LogicException('Membership command completed without checking the predecessor.');
        }

        // The handler validated the predecessor and committed. A later read could see someone else's revision.
        $expected = $command->getExpectedRevision();

        return $changesMembership ? $expected->next() : $expected;
    }

    /**
     * Checks the bound actor under the account writer fence
     */
    public function admit(): void
    {
        if ($this->check === null || !$this->connection->isTransactionActive()) {
            throw new AuthenticationRequired();
        }

        $check = $this->check;
        $this->check = null;
        $check();
    }
}
