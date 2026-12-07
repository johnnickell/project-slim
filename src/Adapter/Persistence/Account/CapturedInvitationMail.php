<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use App\Adapter\Mail\Account\InvitationMail;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use SensitiveParameter;

/**
 * Class CapturedInvitationMail
 *
 * Writes invitations to an explicitly selected private file sink.
 */
final readonly class CapturedInvitationMail
{
    /**
     * Constructs CapturedInvitationMail
     */
    public function __construct(
        private string $directory,
        private PrivateFilePublication $publication = new PrivateFilePublication()
    ) {
    }

    /**
     * Writes a complete private message once per delivery ID
     */
    public function send(
        ActivationDeliveryId|PasswordResetDeliveryId $deliveryId,
        string $recipient,
        #[SensitiveParameter] string $link
    ): bool {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory)) {
            return false;
        }

        $mode = fileperms($this->directory);
        if ($mode === false || ($mode & 0077) !== 0) {
            return false;
        }

        $path = $this->directory.'/'.$deliveryId->toString().'.eml';
        $subject = InvitationMail::SUBJECT;
        if ($deliveryId instanceof PasswordResetDeliveryId) {
            $subject = 'Reset your Project Slim password';
        }
        $message = implode("\r\n", [
            'To: '.$recipient,
            'Subject: '.$subject,
            'Content-Type: text/plain; charset=UTF-8',
            '',
            'Open this link in the local preview to set your password:',
            '',
            $link,
            ''
        ]);
        $matches = static function (string $path) use ($message): bool {
            $existing = @file_get_contents($path);

            return is_string($existing) && hash_equals($existing, $message);
        };

        return $this->publication->publish($path, '.mail-', $message, $matches);
    }
}
