<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Application\Account\CatalogReads;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListPermissionsAction
 */
#[RequiresPermission('READ_PERMISSIONS')]
final readonly class ListPermissionsAction
{
    /**
     * Constructs ListPermissionsAction
     */
    public function __construct(private CatalogReads $catalog, private CatalogResponder $response)
    {
    }

    /**
     * Lists safe Permission definitions for a live Bearer with READ_PERMISSIONS
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResultSet<PermissionView> $page */
        $page = $this->catalog->read(
            AccountActionSecurity::principal($request),
            new ListPermissions(CatalogInput::pagination($request))
        );

        return $this->response->respond($page);
    }
}
