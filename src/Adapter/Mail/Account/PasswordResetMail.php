<?php

declare(strict_types=1);

namespace App\Adapter\Mail\Account;

use Closure;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;

/**
 * Class PasswordResetMail
 *
 * Sends a password recovery link only to the configured local capture sink.
 */
final readonly class PasswordResetMail implements CredentialDeliveryProvider
{
    /**
     * Constructs PasswordResetMail
     *
     * @phpstan-param Closure(PasswordResetDeliveryId, string, string): bool $capture
     */
    public function __construct(
        private PasswordResetGrantRepository $grants,
        private string $origin,
        private Closure $capture
    ) {
    }

    /**
     * @inheritDoc
     */
    public function deliver(CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        if ($invocation->getPurpose() !== 'password_reset') {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $id = PasswordResetDeliveryId::fromString($invocation->getIdempotencyId());
        $grant = $this->grants->getByDeliveryId($id);
        $recipient = $invocation->getEmail()->toString();
        $credential = $invocation->getCredential();
        if (
            $grant === null || !$grant->isIssued() || $recipient !== $grant->getDelivery()->getEmail()->toString()
            || preg_match('/[\r\n]/', $recipient) !== 0 || preg_match('/\A[0-9a-f]{64}\z/', $credential) !== 1
            || !$grant->matchesCredential(PasswordResetCredential::fromString($credential))
        ) {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $fragment = http_build_query(['user_id' => $grant->getUserId()->toString(), 'credential' => $credential]);

        if (!($this->capture)($id, $recipient, $this->origin.'/reset-password/complete#'.$fragment)) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        return CredentialDeliveryOutcome::DELIVERED;
    }
}
