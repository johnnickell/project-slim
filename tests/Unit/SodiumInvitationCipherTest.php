<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class SodiumInvitationCipherTest
 */
final class SodiumInvitationCipherTest extends TestCase
{
    /**
     * Recovers the material under the same checkout delivery key with distinct ciphertext on each issuance
     */
    public function testRecoversMaterialUnderSameKey(): void
    {
        $cipher = new SodiumInvitationCipher(random_bytes(32));
        $material = str_repeat('a', 64);
        $encoded = $cipher->encrypt($material);

        self::assertNotSame($cipher->encrypt($material), $encoded);
        self::assertSame($material, $cipher->decrypt(EncryptedCredentialMaterial::fromString($encoded)));
    }

    /**
     * Rejects material encrypted with another checkout's key
     */
    public function testWrongKeyFailsClosed(): void
    {
        $issuer = new SodiumInvitationCipher(str_repeat('a', 32));
        $reader = new SodiumInvitationCipher(str_repeat('b', 32));
        $material = EncryptedCredentialMaterial::fromString($issuer->encrypt(str_repeat('c', 64)));

        $this->expectException(RuntimeException::class);
        $reader->decrypt($material);
    }

    /**
     * Rejects an incomplete stored envelope
     */
    public function testIncompleteEnvelopeFailsClosed(): void
    {
        $cipher = new SodiumInvitationCipher(random_bytes(32));

        $this->expectException(RuntimeException::class);
        $cipher->decrypt(EncryptedCredentialMaterial::fromString('AA=='));
    }

    /**
     * Rejects a misconfigured key before accepting delivery work
     */
    public function testInvalidKeyLengthFailsClosed(): void
    {
        $this->expectException(RuntimeException::class);

        new SodiumInvitationCipher('wrong-size');
    }
}
