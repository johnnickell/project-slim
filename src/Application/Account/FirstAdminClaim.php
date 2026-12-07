<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface FirstAdminClaim
 */
interface FirstAdminClaim
{
    /**
     * Reads the one setup claim inside the owning write transaction
     */
    public function get(): ?UserId;

    /**
     * Records the first and only claim in the transaction with its User and invitation
     */
    public function record(UserId $id): void;
}
