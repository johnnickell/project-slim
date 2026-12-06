<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use SensitiveParameter;

/**
 * Class CapturedInvitationMail
 *
 * Delivers local invitations only to a private, checkout-owned mailbox.
 */
final readonly class CapturedInvitationMail implements CredentialDeliveryProvider
{
    /**
     * Constructs CapturedInvitationMail
     */
    public function __construct(
        private ActivationGrantRepository $grants,
        private string $directory,
        private string $origin,
        private PrivateFilePublication $publication = new PrivateFilePublication()
    ) {
        AccountSettings::httpsOrigin($origin);
    }

    /**
     * @inheritDoc
     */
    public function deliver(CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        if ($invocation->getActivationOrigin() !== ActivationOrigin::PRIVATE_INVITATION) {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $deliveryId = ActivationDeliveryId::fromString($invocation->getIdempotencyId());
        $grant = $this->grants->getByDeliveryId($deliveryId);
        $recipient = $invocation->getEmail()->toString();
        $credential = $invocation->getCredential();
        if (
            $grant === null || $grant->getOrigin() !== ActivationOrigin::PRIVATE_INVITATION
            || $recipient !== $grant->getDelivery()->getEmail()->toString() || preg_match('/[\r\n]/', $recipient) !== 0
            || preg_match('/\A[0-9a-f]{64}\z/', $credential) !== 1
            || !$grant->matchesCredential(ActivationCredential::fromString($credential))
        ) {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $fragment = http_build_query(['user_id' => $grant->getUserId()->toString(), 'credential' => $credential]);
        $body = implode("\r\n", [
            'To: '.$recipient,
            'Subject: Activate your Project Slim account',
            'Content-Type: text/plain; charset=UTF-8',
            '',
            'Open this link in the local preview to set your password:',
            '',
            $this->origin.'/activate#'.$fragment,
            ''
        ]);
        if (!$this->capture($deliveryId, $body)) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        return CredentialDeliveryOutcome::DELIVERED;
    }

    /**
     * Writes a complete private message once per delivery ID
     */
    private function capture(ActivationDeliveryId $deliveryId, #[SensitiveParameter] string $body): bool
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory)) {
            return false;
        }

        $mode = fileperms($this->directory);
        if ($mode === false || ($mode & 0077) !== 0) {
            return false;
        }

        $path = $this->directory.'/'.$deliveryId->toString().'.eml';

        return $this->publication->publish($path, '.mail-', $body, static function (string $path) use ($body): bool {
            $existing = @file_get_contents($path);

            return is_string($existing) && hash_equals($existing, $body);
        });
    }
}
