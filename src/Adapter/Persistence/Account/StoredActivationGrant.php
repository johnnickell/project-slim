<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use UnexpectedValueException;

/**
 * Class StoredActivationGrant
 */
final class StoredActivationGrant extends ActivationGrant
{
    /**
     * Restores a stored grant and its owned delivery without generating new authority
     */
    public static function hydrate(AccountRow $row): self
    {
        $bootstrap = match ($row->number('bootstrap')) {
            0 => false,
            1 => true,
            default => throw new UnexpectedValueException('Invalid stored bootstrap marker.')
        };

        return new self(
            ActivationOrigin::from($row->text('origin')),
            ActivationGrantId::fromString($row->text('id')),
            UserId::fromString($row->text('user_id')),
            $row->text('digest'),
            $row->time('expires_at'),
            StoredActivationDelivery::hydrate($row),
            $row->nullableTime('consumed_at'),
            $row->nullableTime('revoked_at'),
            $row->number('revision'),
            $bootstrap
        );
    }

    /**
     * Projects complete persisted state for exact comparison and storage
     *
     * @return array<string, string|int|null>
     */
    public static function row(ActivationGrant $grant): array
    {
        $work = $grant->getDelivery();

        return [
            'id'              => $grant->getId()->toString(),
            'user_id'         => $grant->getUserId()->toString(),
            'origin'          => $grant->getOrigin()->value,
            'bootstrap'       => (int) $grant->isBootstrap(),
            'digest'          => $grant->getCredentialHash(),
            'expires_at'      => AccountRow::encodeTime($grant->getExpiresAt()),
            'consumed_at'     => AccountRow::encodeTime($grant->getConsumedAt()),
            'revoked_at'      => AccountRow::encodeTime($grant->getRevokedAt()),
            'revision'        => $grant->getRevision(),
            'delivery_id'     => $work->getId()->toString(),
            'email'           => $work->getEmail()->toString(),
            'ciphertext'      => $work->getEncryptedMaterial()?->reveal(),
            'status'          => $work->getStatus()->value,
            'due_at'          => AccountRow::encodeTime($work->getDueAt()),
            'claim_token'     => $work->getClaimToken()?->toString(),
            'claimed_at'      => AccountRow::encodeTime($work->getClaimedAt()),
            'lease_until'     => AccountRow::encodeTime($work->getLeaseUntil()),
            'attempts'        => $work->getAttemptCount(),
            'last_attempt_at' => AccountRow::encodeTime($work->getLastAttemptAt()),
            'last_outcome_at' => AccountRow::encodeTime($work->getLastOutcomeAt()),
            'last_failure'    => $work->getLastFailure()?->value
        ];
    }
}
