<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetCredentialGenerator;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;

/**
 * Class RandomPasswordResetCredential
 */
final class RandomPasswordResetCredential implements PasswordResetCredentialGenerator
{
    /**
     * @inheritDoc
     */
    public function generate(): PasswordResetCredential
    {
        return PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
    }
}
