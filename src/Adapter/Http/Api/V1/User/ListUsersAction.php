<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\User;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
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
    public function __construct(private QueryBus $queryBus, private UserDirectoryResponder $responder)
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
        /** @var ResultSet<UserView> $page */
        $page = $this->queryBus->fetch(new ListUsers(CatalogInput::pagination($request, users: true)));

        $roles = [];
        try {
            foreach ($page as $user) {
                $roleIds = $user->getRoleIds();
                if ($roleIds === []) {
                    throw new LogicException('The stored User has no Role assignment.');
                }

                foreach ($roleIds as $roleId) {
                    $roleKey = $roleId->toString();
                    if (!isset($roles[$roleKey])) {
                        /** @var RoleView $role */
                        $role = $this->queryBus->fetch(new GetRoleById($roleId));
                        $roles[$roleKey] = $role;
                    }
                }
            }
        } catch (ResourceNotFound $error) {
            throw new LogicException('The assigned Role is unavailable.', previous: $error);
        }

        return $this->responder->respond($page, $roles);
    }
}
