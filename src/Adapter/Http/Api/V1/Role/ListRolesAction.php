<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Application\Account\CatalogReads;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListRolesAction
 */
#[RequiresPermission('READ_ROLES')]
final readonly class ListRolesAction
{
    /**
     * Constructs ListRolesAction
     */
    public function __construct(private CatalogReads $catalogReads, private CatalogResponder $catalogResponder)
    {
    }

    /**
     * Lists safe Role identities for a live Bearer with READ_ROLES
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResultSet<RoleView> $page */
        $page = $this->catalogReads->read(
            AccountActionSecurity::principal($request),
            new ListRoles(CatalogInput::pagination($request))
        );

        return $this->catalogResponder->respond($page);
    }
}
