<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\User;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Application\Account\CatalogReads;
use App\Application\Account\DirectoryUser;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListUsersAction
 */
#[RequiresPermission('READ_USERS')]
final readonly class ListUsersAction
{
    /**
     * Constructs ListUsersAction
     */
    public function __construct(private CatalogReads $catalogReads, private UserDirectoryResponder $responder)
    {
    }

    /**
     * Lists safe User details for the admitted directory reader
     */
    #[OpenApiOperation(
        'account_users_list',
        'List Users',
        UserDirectoryResponder::class,
        [],
        origin: 'Configured HTTPS transport; Origin, if sent, must match',
        queryParameters: [
            'page'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25],
            'sort'     => ['type' => 'string', 'enum' => ['ID', 'Created'], 'default' => 'Created'],
            'order'    => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'asc']
        ]
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResultSet<DirectoryUser> $page */
        $page = $this->catalogReads->read(
            AccountActionSecurity::principal($request),
            new ListUsers(CatalogInput::pagination($request, users: true))
        );

        return $this->responder->respond($page);
    }
}
