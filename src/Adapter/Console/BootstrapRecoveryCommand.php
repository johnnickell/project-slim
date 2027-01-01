<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use Closure;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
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
use Symfony\Component\Console\Input\InputOption;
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
     * @phpstan-param 'invitation'|'deliver' $entry
     * @phpstan-param Closure(): ActivationGrantRepository $openActivationGrants
     */
    public function __construct(
        private readonly string $entry,
        private readonly SynchronousCommandBus $commandBus,
        private readonly QueryBus $queryBus,
        private readonly Closure $openActivationGrants,
        private readonly SystemId $systemId
    ) {
        parent::__construct('access:bootstrap:'.$entry);
        $this->addOption('confirm', null, InputOption::VALUE_NONE, 'Confirm an invitation write');
        if ($entry === 'deliver') {
            $this->setDescription('Attempt delivery of the exact current bootstrap invitation')
                ->addArgument('delivery-id', InputArgument::REQUIRED, 'Exact current invitation delivery ID')
                ->addUsage('DELIVERY_ID --confirm');

            return;
        }

        $this->setDescription('Inspect or recover the original User’s current bootstrap invitation')
            ->addArgument('user-id', InputArgument::REQUIRED, 'Original Bootstrap User ID')
            ->addArgument('operation', InputArgument::OPTIONAL, 'retry or resend (omit to inspect)')
            ->addArgument('delivery-id', InputArgument::OPTIONAL, 'Exact current invitation delivery ID')
            ->addUsage('USER_ID')
            ->addUsage('USER_ID retry DELIVERY_ID --confirm')
            ->addUsage('USER_ID resend DELIVERY_ID --confirm');
    }

    /**
     * Runs inspection or recovery for a marked bootstrap invitation
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $write = $output->writeln(...);
        $operation = $this->entry === 'deliver' ? 'deliver' : $input->getArgument('operation');
        $delivery = $input->getArgument('delivery-id');
        $confirm = $input->getOption('confirm') === true;
        $validOperation = $this->entry === 'deliver' || in_array($operation, [null, 'retry', 'resend'], true);
        $validArguments = $operation === null ? $delivery === null && !$confirm : is_string($delivery) && $confirm;
        if (!$validOperation || !$validArguments) {
            $write('See command help for inspection syntax. Invitation writes require a delivery ID and --confirm.');

            return self::INVALID;
        }

        try {
            $user = $this->entry === 'invitation' ? $input->getArgument('user-id') : null;
            $userId = $this->entry === 'invitation' ? UserId::fromString(is_string($user) ? $user : '') : null;
            $deliveryId = is_string($delivery) ? ActivationDeliveryId::fromString($delivery) : null;
        } catch (Throwable) {
            $write('Use valid User and delivery IDs from bootstrap inspection.');

            return self::INVALID;
        }

        try {
            if ($userId === null && $deliveryId !== null) {
                $userId = ($this->openActivationGrants)()->getByDeliveryId($deliveryId)?->getUserId();
            }
            if ($userId === null) {
                $write('No current bootstrap invitation was confirmed. Absence does not prove rollback.');

                return self::FAILURE;
            }

            $user = $this->queryBus->fetch(new GetUserById($userId));
            $invitation = $this->queryBus->fetch(new FindInvitationDeliveryStatus($userId));
            if (
                !$user instanceof UserView || !$user->getUserId()->equals($userId)
                || !$invitation instanceof InvitationDeliveryStatusView || !$invitation->getUserId()->equals($userId)
                || !$invitation->isBootstrap()
            ) {
                $write('No current bootstrap invitation was confirmed. Absence does not prove rollback.');

                return self::FAILURE;
            }

            if ($deliveryId === null) {
                $write('Bootstrap User ID: '.$userId->toString());
                $write('User state: '.$user->getState()->value);
                $write('Delivery ID: '.$invitation->getActivationDeliveryId()->toString());
                $write('Delivery status: '.$invitation->getStatus()->value);
                $write('Expires: '.$invitation->getExpiresAt()->format(DATE_ATOM));
                $write('This is current state, not a historical bootstrap receipt.');

                return self::SUCCESS;
            }

            if (
                $user->getState() !== UserState::PENDING_ACTIVATION
                || !$invitation->getActivationDeliveryId()->equals($deliveryId)
            ) {
                $write('Recovery refused. Inspect the pending User and exact invitation generation.');

                return self::FAILURE;
            }

            $this->commandBus->execute(match ($operation) {
                'deliver' => new DeliverUserInvitation($this->systemId, $userId, $deliveryId),
                'retry' => new RetryInvitationDelivery($this->systemId, $userId, $deliveryId),
                'resend' => new ResendInvitationDelivery($this->systemId, $userId, $deliveryId)
            });
        } catch (StateConflict) {
            $write('Recovery refused for this invitation. Inspect its current state before retrying.');

            return self::FAILURE;
        } catch (Throwable) {
            $write('Could not confirm the operation. Inspect the original User and invitation before retrying.');
            $write('Absence or a failed read does not prove rollback.');

            return self::FAILURE;
        }

        $write('Recovery command finished. Inspect the current invitation status; this is not proof of delivery.');

        return self::SUCCESS;
    }
}
