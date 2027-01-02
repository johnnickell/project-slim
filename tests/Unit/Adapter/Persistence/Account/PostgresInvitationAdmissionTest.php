<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresInvitationAdmission;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresInvitationAdmissionTest
 */
final class PostgresInvitationAdmissionTest extends TestCase
{
    /**
     * Checks the command actor rather than the invitee and consumes admission once
     */
    public function testChecksTheCommandActorOnce(): void
    {
        $actor = UserId::generate();
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::anything(), [$actor->toString(), 'active'])->willReturn(1);
        $admission = new PostgresInvitationAdmission();
        $message = CommandMessage::create(new InvitePendingUser(
            $actor,
            UserId::generate(),
            EmailAddress::fromString('invitee@example.test')
        ));

        $this->expectException(PermissionDenied::class);
        $admission->process($message, static function () use ($admission, $connection): void {
            $admission->admit($connection);
            $admission->admit($connection);
        });
    }

    /**
     * Refuses an ordinary invitation without a persisted active actor grant
     */
    public function testRefusesAMissingGrant(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $admission = new PostgresInvitationAdmission();
        $message = CommandMessage::create(new InvitePendingUser(
            UserId::generate(),
            UserId::generate(),
            EmailAddress::fromString('invitee@example.test')
        ));

        $this->expectException(PermissionDenied::class);
        $admission->process($message, static fn () => $admission->admit($connection));
    }

    /**
     * Rejects an actor that cannot hold an ordinary invitation grant
     */
    public function testRefusesANonUserActorWithoutLookingUpAGrant(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchOne');
        $admission = new PostgresInvitationAdmission();
        $message = CommandMessage::create(new InvitePendingUser(
            SystemId::generate(),
            UserId::generate(),
            EmailAddress::fromString('invitee@example.test')
        ));

        $this->expectException(PermissionDenied::class);
        $admission->process($message, static fn () => $admission->admit($connection));
    }

    /**
     * Leaves invitation delivery outside ordinary issuance admission
     */
    public function testLeavesDeliveryUntouched(): void
    {
        $message = CommandMessage::create(new DeliverUserInvitation(
            SystemId::generate(),
            UserId::generate(),
            ActivationDeliveryId::generate()
        ));

        new PostgresInvitationAdmission()->process($message, static fn (CommandMessage $dispatched) =>
            self::assertSame($message, $dispatched));
    }
}
