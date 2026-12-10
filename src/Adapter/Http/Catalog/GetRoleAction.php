<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Application\Account\CatalogReads;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetRoleAction
 */
#[RequiresPermission('READ_ROLES')]
final readonly class GetRoleAction
{
    /**
     * Constructs GetRoleAction
     */
    public function __construct(private CatalogReads $catalog, private CatalogResponder $response)
    {
    }

    /**
     * Returns a Role identity without its membership
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var RoleView $role */
        $role = $this->catalog->read(
            AccountActionSecurity::principal($request),
            new GetRoleById(RoleId::fromString(CatalogInput::id($request, 'roleId')))
        );

        return $this->response->respond($role);
    }
}
