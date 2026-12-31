<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class BootstrapRecoveryCommand
 *
 * Limits local inspection and recovery to the original bootstrap invitation.
 */
final class BootstrapRecoveryCommand extends Command
{
    /**
     * Constructs BootstrapRecoveryCommand
     *
     * @param 'status'|'deliver'|'retry'|'resend' $operation
     */
    public function __construct(
        private readonly string $operation,
        private readonly SynchronousCommandBus $commandBus,
        private readonly QueryBus $queryBus,
        private readonly SystemId $systemId
    ) {
        parent::__construct('access:bootstrap:'.$operation);
        $this->addArgument('user-id', InputArgument::REQUIRED, 'Original Bootstrap User ID');
        if ($operation !== 'status') {
            $this->addArgument('delivery-id', InputArgument::REQUIRED, 'Exact invitation delivery ID');
        }
    }

    /**
     * Runs inspection or recovery for a marked bootstrap invitation
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $write = $output->writeln(...);
        $user = $input->getArgument('user-id');
        $delivery = $this->operation === 'status' ? null : $input->getArgument('delivery-id');
        try {
            $userId = UserId::fromString(is_string($user) ? $user : '');
            $deliveryId = $delivery === null ? null : ActivationDeliveryId::fromString(
                is_string($delivery) ? $delivery : ''
            );
        } catch (Throwable) {
            $write('Use valid User and delivery IDs from bootstrap inspection.');

            return 2;
        }

        try {
            $user = $this->queryBus->fetch(new GetUserById($userId));
            $invitation = $this->queryBus->fetch(new FindInvitationDeliveryStatus($userId));
            if (
                !$user instanceof UserView || !$user->getUserId()->equals($userId)
                || !$invitation instanceof InvitationDeliveryStatusView || !$invitation->getUserId()->equals($userId)
                || !$invitation->isBootstrap()
            ) {
                $write('No current bootstrap invitation was confirmed. Absence does not prove rollback.');

                return 1;
            }

            if ($deliveryId === null) {
                $write('Bootstrap User ID: '.$userId->toString());
                $write('User state: '.$user->getState()->value);
                $write('Delivery ID: '.$invitation->getActivationDeliveryId()->toString());
                $write('Delivery status: '.$invitation->getStatus()->value);
                $write('Expires: '.$invitation->getExpiresAt()->format(DATE_ATOM));

                return 0;
            }

            if (
                $user->getState() !== UserState::PENDING_ACTIVATION
                || !$invitation->getActivationDeliveryId()->equals($deliveryId)
            ) {
                $write('Recovery refused. Inspect the pending User and exact invitation generation.');

                return 1;
            }

            $this->commandBus->execute(match ($this->operation) {
                'deliver' => new DeliverUserInvitation($this->systemId, $userId, $deliveryId),
                'retry' => new RetryInvitationDelivery($this->systemId, $userId, $deliveryId),
                'resend' => new ResendInvitationDelivery($this->systemId, $userId, $deliveryId)
            });
        } catch (StateConflict) {
            $write('Recovery refused for this invitation. Inspect its current state before retrying.');

            return 1;
        } catch (Throwable) {
            $write('Could not confirm the operation. Inspect this User and invitation before retrying.');

            return 1;
        }

        $write('Recovery command finished. Inspect the current invitation status; this is not proof of delivery.');

        return 0;
    }
}
