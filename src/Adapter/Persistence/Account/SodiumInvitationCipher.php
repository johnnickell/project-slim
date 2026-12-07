<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Class SodiumInvitationCipher
 *
 * Protects recoverable account mail credential material under a purpose-specific key.
 */
final readonly class SodiumInvitationCipher implements InvitationDeliveryCipher, PasswordResetDeliveryCipher
{
    private SensitiveParameterValue $key;

    /**
     * Constructs SodiumInvitationCipher
     */
    public function __construct(#[SensitiveParameter] string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Invalid local delivery key length.');
        }

        $this->key = new SensitiveParameterValue($key);
    }

    /**
     * @inheritDoc
     */
    public function encrypt(#[SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plaintext, $nonce, $this->keyBytes()));
    }

    /**
     * @inheritDoc
     */
    public function decrypt(EncryptedCredentialMaterial $encryptedMaterial): string
    {
        $encoded = base64_decode($encryptedMaterial->reveal(), true);
        if (
            $encoded === false
            || strlen($encoded) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES
        ) {
            throw new RuntimeException('Invalid invitation delivery material.');
        }

        $plaintext = sodium_crypto_secretbox_open(
            substr($encoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($encoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->keyBytes()
        );
        if ($plaintext === false) {
            throw new RuntimeException('Invalid invitation delivery material.');
        }

        return $plaintext;
    }

    /**
     * Retrieves the local delivery key for one operation
     */
    private function keyBytes(): string
    {
        /** @var string $key */
        $key = $this->key->getValue();

        return $key;
    }
}
