<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Command\CommandFilter;
use Fight\Common\Domain\Messaging\Command\CommandMessage;

/**
 * Class PostgresInvitationAdmission
 */
final class PostgresInvitationAdmission implements CommandFilter
{
    private ?UserId $actor = null;

    /**
     * @inheritDoc
     */
    public function process(CommandMessage $commandMessage, callable $next): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof InvitePendingUser) {
            $next($commandMessage);

            return;
        }

        $actor = $command->getActorId();
        $previousActor = $this->actor;
        $this->actor = $actor instanceof UserId ? $actor : null;
        try {
            $next($commandMessage);
        } finally {
            $this->actor = $previousActor;
        }
    }

    /**
     * Checks and locks the command actor's current grant inside the fenced transaction
     */
    public function admit(Connection $connection): void
    {
        $actor = $this->actor ?? throw new PermissionDenied();
        $this->actor = null;
        $grant = $connection->fetchOne(
            'SELECT 1 FROM account_invitation_grant g JOIN account_user u ON u.id = g.user_id
             WHERE g.user_id = ? AND u.state = ? FOR SHARE OF g',
            [$actor->toString(), UserState::ACTIVE->value]
        );
        if ($grant === false) {
            throw new PermissionDenied();
        }
    }
}
