<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;

/**
 * Class RandomActivationCredential
 */
final class RandomActivationCredential implements ActivationCredentialGenerator
{
    /**
     * @inheritDoc
     */
    public function generate(): ActivationCredential
    {
        return ActivationCredential::fromString(bin2hex(random_bytes(32)));
    }
}
