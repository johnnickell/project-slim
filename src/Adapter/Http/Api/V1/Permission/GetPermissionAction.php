<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Permission;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Application\Account\CatalogReads;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetPermissionAction
 */
#[RequiresPermission('READ_PERMISSIONS')]
final readonly class GetPermissionAction
{
    /**
     * Constructs GetPermissionAction
     */
    public function __construct(private CatalogReads $catalogReads, private CatalogResponder $catalogResponder)
    {
    }

    /**
     * Returns the named Permission definition for a live Bearer with READ_PERMISSIONS
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var PermissionView $permission */
        $permission = $this->catalogReads->read(
            AccountActionSecurity::principal($request),
            new GetPermissionById(PermissionId::fromString(CatalogInput::id($request, 'permissionId')))
        );

        return $this->catalogResponder->respond($permission);
    }
}
