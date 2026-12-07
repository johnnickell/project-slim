<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account;

use App\Application\Account\AttemptPasswordResetDelivery;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\EventSubscriber\PasswordResetDeliverySubscriber;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\DeliverPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Event\PasswordResetRequested;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Event\Sync\SimpleEventDispatcher;
use Fight\Common\Application\Messaging\Command\CommandBus;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class AttemptPasswordResetDeliveryTest
 */
final class AttemptPasswordResetDeliveryTest extends TestCase
{
    /**
     * Contains a failed delivery command without retrying or failing the committed event
     */
    public function testDeliveryFailureDoesNotEscapeCommittedRequestEvent(): void
    {
        $commands = $this->createMock(CommandBus::class);
        $commands->expects(self::once())->method('execute')->with(self::isInstanceOf(DeliverPasswordReset::class))
            ->willThrowException(new RuntimeException('Synthetic delivery dispatch failure'));
        $events = new SimpleEventDispatcher();
        $events->register(new AttemptPasswordResetDelivery(new PasswordResetDeliverySubscriber($commands)));

        $events->trigger(new PasswordResetRequested(
            UserId::generate(), PasswordResetDeliveryId::generate(), new DateTimeImmutable('2030-01-02T12:00:00Z')
        ));
    }
}
