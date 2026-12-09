<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Attribute\RequiresPermission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\Common\Application\Messaging\Query\QueryBus;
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
    public function __construct(private QueryBus $queries, private CatalogResponder $response)
    {
    }

    /**
     * Returns the named Permission definition for a live Bearer with READ_PERMISSIONS
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $id = PermissionId::fromString(CatalogInput::id($request, 'permissionId'));
        /** @var PermissionView $permission */
        $permission = $this->queries->fetch(new GetPermissionById($id));

        return $this->response->respond($permission);
    }
}
