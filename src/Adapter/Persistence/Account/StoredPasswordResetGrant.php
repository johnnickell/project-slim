<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\User\RecoveryAuthority;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class StoredPasswordResetGrant
 */
final class StoredPasswordResetGrant extends PasswordResetGrant
{
    /**
     * Restores a generation and its original recovery binding
     */
    public static function hydrate(AccountRow $row): self
    {
        return new self(
            PasswordResetGrantId::fromString($row->text('id')),
            UserId::fromString($row->text('user_id')),
            $row->text('digest'),
            $row->time('expires_at'),
            StoredPasswordResetDelivery::hydrate($row),
            new RecoveryAuthority($row->number('authentication_version'), $row->number('canonical_email_revision')),
            $row->nullableTime('consumed_at'),
            $row->nullableTime('revoked_at'),
            $row->number('revision')
        );
    }

    /**
     * Projects complete state for exact comparison and storage
     *
     * @return array<string, string|int|null>
     */
    public static function row(PasswordResetGrant $grant): array
    {
        $delivery = $grant->getDelivery();
        $authority = $grant->getAuthority();

        return [
            'id'                       => $grant->getId()->toString(),
            'user_id'                  => $grant->getUserId()->toString(),
            'authentication_version'   => $authority->getAuthenticationVersion(),
            'canonical_email_revision' => $authority->getCanonicalEmailRevision(),
            'digest'                   => $grant->getCredentialHash(),
            'expires_at'               => AccountRow::encodeTime($grant->getExpiresAt()),
            'consumed_at'              => AccountRow::encodeTime($grant->getConsumedAt()),
            'revoked_at'               => AccountRow::encodeTime($grant->getRevokedAt()),
            'revision'                 => $grant->getRevision(),
            'delivery_id'              => $delivery->getId()->toString(),
            'email'                    => $delivery->getEmail()->toString(),
            'ciphertext'               => $delivery->getEncryptedMaterial()?->reveal(),
            'status'                   => $delivery->getStatus()->value,
            'due_at'                   => AccountRow::encodeTime($delivery->getDueAt()),
            'claim_token'              => $delivery->getClaimToken()?->toString(),
            'claimed_at'               => AccountRow::encodeTime($delivery->getClaimedAt()),
            'lease_until'              => AccountRow::encodeTime($delivery->getLeaseUntil()),
            'attempts'                 => $delivery->getAttemptCount(),
            'last_attempt_at'          => AccountRow::encodeTime($delivery->getLastAttemptAt()),
            'last_outcome_at'          => AccountRow::encodeTime($delivery->getLastOutcomeAt()),
            'last_failure'             => $delivery->getLastFailure()?->value
        ];
    }
}
