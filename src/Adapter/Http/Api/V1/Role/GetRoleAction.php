<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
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
    public function __construct(private CatalogReads $catalogReads, private CatalogResponder $catalogResponder)
    {
    }

    /**
     * Returns a Role identity without its membership
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var RoleView $role */
        $role = $this->catalogReads->read(
            AccountActionSecurity::principal($request),
            new GetRoleById(RoleId::fromString(CatalogInput::id($request, 'roleId')))
        );

        return $this->catalogResponder->respond($role);
    }
}
