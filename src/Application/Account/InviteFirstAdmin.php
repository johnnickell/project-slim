<?php

declare(strict_types=1);

namespace App\Application\Account;

use DateInterval;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;

/**
 * Class InviteFirstAdmin
 *
 * Claims bootstrap once and requests package delivery after commit
 */
final readonly class InviteFirstAdmin
{
    /**
     * Constructs InviteFirstAdmin
     */
    public function __construct(
        private FirstAdminClaim $claim,
        private TransactionalUnitOfWork $unitOfWork,
        private UserRepository $users,
        private FirstAdminRole $roles,
        private ActivationGrantRepository $grants,
        private ActivationCredentialGenerator $credentials,
        private InvitationDeliveryCipher $cipher,
        private Clock $clock,
        private CommandBus $commands
    ) {
    }

    /**
     * Creates the first administrator invitation or recovers the same address's existing delivery
     */
    public function invite(EmailAddress $email): CredentialDeliveryStatus
    {
        /** @var ActivationGrant $grant */
        $grant = $this->unitOfWork->commitTransactional(function () use ($email): ActivationGrant {
            $existingId = $this->claim->get();
            if ($existingId !== null) {
                $user = $this->users->getById($existingId);
                if ($user === null || $user->getEmail()->canonical() !== $email->canonical()) {
                    throw new StateConflict('First administrator setup is already claimed.');
                }

                return $this->existingGrant($user->getId());
            }

            $now = $this->clock->now();
            $role = Role::defineManaged(RoleId::generate(), RoleName::fromString(Role::SUPER_ADMIN_NAME), [], $now);
            $this->roles->add($role);
            $user = User::invite(UserId::generate(), $email, $now);
            $user->assignRole($role->getId(), $now);
            if (!$this->users->addWithRoleAssignments($user, [$role])) {
                throw new LogicException('First administrator Role could not be assigned.');
            }

            $credential = $this->credentials->generate();
            $grant = ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $user->getId(),
                $credential,
                $now,
                $now->add(new DateInterval('P7D')),
                $user->getEmail(),
                $this->cipher->encrypt($credential->toString())
            );
            if (!$this->grants->add($grant)) {
                throw new LogicException('First administrator grant could not be persisted.');
            }

            $this->claim->record($user->getId());

            return $grant;
        });

        $id = $grant->getDelivery()->getId();
        foreach ($this->grants->findDue($this->clock->now(), 1) as $due) {
            if ($id->equals($due->getDeliveryId())) {
                $this->commands->execute(new DeliverUserInvitation(SystemId::generate(), $grant->getUserId(), $id));
            }
        }

        $current = $this->grants->getByDeliveryId($id);
        if ($current === null) {
            throw new LogicException('First administrator delivery state is missing.');
        }

        return $current->getDelivery()->getStatus();
    }

    /**
     * Retrieves the original account's current private invitation for repeat delivery
     */
    private function existingGrant(UserId $id): ActivationGrant
    {
        $grant = $this->grants->getLatestByUserId($id);
        if ($grant === null || $grant->getOrigin() !== ActivationOrigin::PRIVATE_INVITATION) {
            throw new LogicException('First administrator invitation state is missing.');
        }

        return $grant;
    }
}
