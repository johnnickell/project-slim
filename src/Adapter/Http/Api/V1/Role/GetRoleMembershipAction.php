<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Application\Account\GetRoleMembership;
use App\Application\Account\RoleMembership;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetRoleMembershipAction
 */
#[RequiresPermission('READ_ROLES')]
#[RequiresPermission('READ_PERMISSIONS')]
final readonly class GetRoleMembershipAction
{
    /**
     * Constructs GetRoleMembershipAction
     */
    public function __construct(private QueryBus $queryBus, private CatalogResponder $catalogResponder)
    {
    }

    /**
     * Returns one Role revision and its assigned Permissions for a caller admitted to both catalogs
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var RoleMembership $membership */
        $membership = $this->queryBus->fetch(
            new GetRoleMembership(RoleId::fromString(CatalogInput::id($request, 'roleId')))
        );

        return $this->catalogResponder->respond($membership);
    }
}
