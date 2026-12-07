<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class StoredActivationDelivery
 */
final class StoredActivationDelivery extends ActivationDelivery
{
    /**
     * Restores all issued or terminal delivery state from the stored grant row
     */
    public static function hydrate(AccountRow $row): self
    {
        $material = $row->nullableText('ciphertext');
        $claim = $row->nullableText('claim_token');
        $failure = $row->nullableText('last_failure');

        return new self(
            ActivationDeliveryId::fromString($row->text('delivery_id')),
            UserId::fromString($row->text('user_id')),
            EmailAddress::fromString($row->text('email')),
            $material === null ? null : EncryptedCredentialMaterial::fromString($material),
            $row->time('expires_at'),
            $row->time('due_at'),
            CredentialDeliveryStatus::from($row->text('status')),
            $claim === null ? null : CredentialDeliveryClaimToken::fromString($claim),
            $row->nullableTime('claimed_at'),
            $row->nullableTime('lease_until'),
            $row->number('attempts'),
            $row->nullableTime('last_attempt_at'),
            $row->nullableTime('last_outcome_at'),
            $failure === null ? null : CredentialDeliveryFailure::from($failure)
        );
    }
}
