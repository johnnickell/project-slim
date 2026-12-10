<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;

/**
 * Class RoleMembership
 */
final readonly class RoleMembership
{
    /**
     * Constructs RoleMembership
     *
     * @phpstan-param list<PermissionView> $permissions
     */
    public function __construct(public RoleId $roleId, public RoleRevision $revision, public array $permissions)
    {
    }
}
