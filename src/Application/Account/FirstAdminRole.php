<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Domain\AccessControl\Role\Role;

/**
 * Interface FirstAdminRole
 */
interface FirstAdminRole
{
    /**
     * Persists the installation administrator Role inside the setup transaction
     */
    public function add(Role $role): void;
}
