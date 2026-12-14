<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Permission;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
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
    public function __construct(private CatalogReads $catalogReads, private CatalogResponder $catalogResponder)
    {
    }

    /**
     * Lists safe Permission definitions for a live Bearer with READ_PERMISSIONS
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResultSet<PermissionView> $page */
        $page = $this->catalogReads->read(
            AccountActionSecurity::principal($request),
            new ListPermissions(CatalogInput::pagination($request))
        );

        return $this->catalogResponder->respond($page);
    }
}
