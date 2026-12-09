<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Attribute\RequiresPermission;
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
    public function __construct(private QueryBus $queries, private CatalogResponder $response)
    {
    }

    /**
     * Returns one Role revision and its assigned Permissions for a caller admitted to both catalogs
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $id = RoleId::fromString(CatalogInput::id($request, 'roleId'));
        /** @var RoleMembership $membership */
        $membership = $this->queries->fetch(new GetRoleMembership($id));

        return $this->response->respond($membership);
    }
}
