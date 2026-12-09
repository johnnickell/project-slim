<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Attribute\RequiresPermission;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\Common\Application\Messaging\Query\QueryBus;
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
    public function __construct(private QueryBus $queries, private CatalogResponder $response)
    {
    }

    /**
     * Lists safe Role identities for a live Bearer with READ_ROLES
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResultSet<RoleView> $page */
        $page = $this->queries->fetch(new ListRoles(CatalogInput::pagination($request)));

        return $this->response->respond($page);
    }
}
