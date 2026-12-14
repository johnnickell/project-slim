<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Query\QueryBus;

/**
 * Class CatalogReads
 */
final readonly class CatalogReads
{
    /**
     * Constructs CatalogReads
     */
    public function __construct(private QueryBus $queries)
    {
    }

    /**
     * Reads only the catalog the current actor is entitled to inspect
     */
    public function read(
        ?AccountPrincipal $actor,
        ListRoles|GetRoleById|ListPermissions|GetPermissionById|GetRoleMembership
        |ListDirectoryUsers|GetDirectoryUser $query
    ): mixed {
        if ($actor === null) {
            throw new AuthenticationRequired();
        }

        $required = match (true) {
            $query instanceof ListRoles, $query instanceof GetRoleById => ['READ_ROLES'],
            $query instanceof ListPermissions, $query instanceof GetPermissionById => ['READ_PERMISSIONS'],
            $query instanceof GetRoleMembership => ['READ_ROLES', 'READ_PERMISSIONS'],
            $query instanceof ListDirectoryUsers, $query instanceof GetDirectoryUser => ['READ_USERS']
        };
        foreach ($required as $permission) {
            if (!in_array($permission, $actor->view['permissions'], true)) {
                throw new PermissionDenied();
            }
        }

        return $this->queries->fetch($query);
    }
}
