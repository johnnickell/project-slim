<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use Closure;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use Throwable;

/**
 * Class BootstrapConsole
 *
 * Admits exact local bootstrap operations and reports only safe attempt information.
 */
final readonly class BootstrapConsole
{
    /**
     * Constructs BootstrapConsole
     */
    public function __construct(
        private SynchronousCommandBus $commandBus,
        private QueryBus $queryBus,
        private SystemId $systemId
    ) {
    }

    /**
     * Runs one named command without invoking any remote transport
     *
     * @phpstan-param list<string> $arguments
     */
    public function run(array $arguments, Closure $write): int
    {
        $command = $arguments[0] ?? '';
        if ($command === 'access:bootstrap:admin') {
            return $this->bootstrap($arguments, $write);
        }

        $status = $command === 'access:bootstrap:status';
        $recoveryCommands = ['access:bootstrap:deliver', 'access:bootstrap:retry', 'access:bootstrap:resend'];
        $recovery = in_array($command, $recoveryCommands, true);
        $valid = $status ? count($arguments) === 2 : $recovery && count($arguments) === 3;
        if (!$valid) {
            $write('Usage: access:bootstrap:admin --confirm ADDRESS');
            $write('       access:bootstrap:status USER_ID');
            $write('       access:bootstrap:deliver|retry|resend USER_ID DELIVERY_ID');

            return 2;
        }

        try {
            $userId = UserId::fromString($arguments[1]);
            $delivery = $arguments[2] ?? null;
            $deliveryId = $delivery === null ? null : ActivationDeliveryId::fromString($delivery);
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

            $this->commandBus->execute(match ($command) {
                'access:bootstrap:deliver' => new DeliverUserInvitation($this->systemId, $userId, $deliveryId),
                'access:bootstrap:retry' => new RetryInvitationDelivery($this->systemId, $userId, $deliveryId),
                'access:bootstrap:resend' => new ResendInvitationDelivery($this->systemId, $userId, $deliveryId)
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

    /**
     * Dispatches confirmed setup once and prints the attempt ID before dispatch
     *
     * @phpstan-param list<string> $arguments
     */
    private function bootstrap(array $arguments, Closure $write): int
    {
        if (count($arguments) !== 3 || $arguments[1] !== '--confirm') {
            $write('Super Admin bootstrap requires --confirm and one mailbox address.');

            return 2;
        }

        try {
            $address = $arguments[2];
            if (
                strlen($address) > 254 || str_contains($address, '"')
                || filter_var($address, FILTER_VALIDATE_EMAIL) === false
            ) {
                throw new InvalidArgumentException();
            }

            $email = EmailAddress::fromString(EmailAddress::fromString($address)->canonical());
        } catch (Throwable) {
            $write('Enter a valid mailbox address.');

            return 2;
        }

        $userId = UserId::generate();
        $write('Bootstrap User ID: '.$userId->toString());
        try {
            $this->commandBus->execute(new BootstrapSuperAdmin($this->systemId, $userId, $email));
        } catch (StateConflict) {
            $write('Super Admin bootstrap refused. Check installation eligibility and the managed catalog.');

            return 1;
        } catch (Throwable) {
            $write('Bootstrap may have committed. Inspect this attempt before retrying.');

            return 1;
        }

        $write('Pending Super Admin prepared. Delivery is handled separately.');

        return 0;
    }
}
