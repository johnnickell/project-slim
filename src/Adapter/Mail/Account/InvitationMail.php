<?php

declare(strict_types=1);

namespace App\Adapter\Mail\Account;

use App\Adapter\Persistence\Account\AccountSettings;
use Closure;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\Common\Application\Mail\MailService;
use Fight\Common\Application\Mail\Message\MailMessage;
use RuntimeException;
use SensitiveParameter;

/**
 * Class InvitationMail
 *
 * Formats private invitations only for matching persisted grants.
 */
final readonly class InvitationMail implements CredentialDeliveryProvider
{
    public const string SUBJECT = 'Activate your Project Slim account';

    /**
     * Constructs InvitationMail
     *
     * @phpstan-param Closure(ActivationDeliveryId, string, string): bool $send
     */
    public function __construct(
        private ActivationGrantRepository $grants,
        private string $origin,
        private Closure $send
    ) {
        AccountSettings::httpsOrigin($origin);
    }

    /**
     * Checks which of two explicit invitation transports is selected
     */
    public static function usesCapture(#[SensitiveParameter] string|false $dsn, string|false $capture): bool
    {
        if ($dsn === false && $capture !== false) {
            return true;
        }

        if ($capture === false && $dsn !== false && preg_match('~\Asmtps?://[^\s()]+\z~', $dsn) === 1) {
            return false;
        }

        throw new RuntimeException('Configure either private invitation capture or one SMTP mail transport.');
    }

    /**
     * Creates a provider that sends authorized invitations with the configured Common mail service
     */
    public static function throughMailer(
        ActivationGrantRepository $grants,
        string $origin,
        MailService $mailer,
        string|false $sender
    ): self {
        if ($sender === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Configure a valid invitation mail sender.');
        }

        return new self($grants, $origin, static function (
            ActivationDeliveryId $id,
            string $recipient,
            #[SensitiveParameter] string $link
        ) use (
            $mailer,
            $sender
        ): bool {
            $body = "Open this link to set your password:\r\n\r\n".$link."\r\n";
            $message = $mailer->createMessage()->setSubject(self::SUBJECT)->addFrom($sender)->addTo($recipient)
                ->addContent($body, MailMessage::CONTENT_TYPE_PLAIN);
            // The package worker records a recoverable, redacted outcome if the send throws.
            $mailer->send($message);

            return true;
        });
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
        if (!($this->send)($deliveryId, $recipient, $this->origin.'/activate#'.$fragment)) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        return CredentialDeliveryOutcome::DELIVERED;
    }
}
