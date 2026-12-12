<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\StateConflict;

/**
 * Class RoleWritePredecessor
 */
final readonly class RoleWritePredecessor
{
    /**
     * Reads the response predecessor under the writer fence, without a later post-commit read
     */
    public static function read(RoleRepository $roleRepository, RoleId $roleId, RoleRevision $revision): Role
    {
        $role = $roleRepository->getById($roleId) ?? throw new ResourceNotFound();
        if (!$role->getRevision()->equals($revision)) {
            throw new StateConflict();
        }

        return $role;
    }
}
