<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\EventSubscriber\PasswordResetDeliverySubscriber;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Event\PasswordResetRequested;
use Fight\Common\Application\Messaging\Event\EventSubscriber;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Throwable;

/**
 * Class AttemptPasswordResetDelivery
 */
final readonly class AttemptPasswordResetDelivery implements EventSubscriber
{
    /**
     * Constructs AttemptPasswordResetDelivery
     */
    public function __construct(private PasswordResetDeliverySubscriber $delivery)
    {
    }

    /**
     * @inheritDoc
     */
    public static function eventRegistration(): array
    {
        return [PasswordResetRequested::class => 'onPasswordResetRequested'];
    }

    /**
     * Attempts delivery without changing the result of issuance or recording a guessed delivery outcome
     */
    public function onPasswordResetRequested(EventMessage $event): void
    {
        try {
            $this->delivery->onPasswordResetRequested($event);
        } catch (Throwable) {
            // Issuance already committed; only the delivery worker owns its outcome.
        }
    }
}
