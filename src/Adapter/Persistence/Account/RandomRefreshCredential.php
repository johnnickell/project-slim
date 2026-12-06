<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\RefreshCredentialGenerator;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;

/**
 * Class RandomRefreshCredential
 */
final class RandomRefreshCredential implements RefreshCredentialGenerator
{
    /**
     * @inheritDoc
     */
    public function generate(): RefreshCredential
    {
        return RefreshCredential::fromString(bin2hex(random_bytes(32)));
    }
}
