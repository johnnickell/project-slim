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
    public function __construct(private RoleId $roleId, private RoleRevision $revision, private array $permissions)
    {
    }

    /**
     * Returns the Role identifier
     */
    public function roleId(): RoleId
    {
        return $this->roleId;
    }

    /**
     * Returns the Role revision for this membership snapshot
     */
    public function revision(): RoleRevision
    {
        return $this->revision;
    }

    /**
     * Returns the assigned permissions
     *
     * @phpstan-return list<PermissionView>
     */
    public function permissions(): array
    {
        return $this->permissions;
    }
}
