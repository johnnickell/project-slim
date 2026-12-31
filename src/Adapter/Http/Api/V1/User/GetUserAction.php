<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\User;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetUserAction
 */
#[RequiresPermission('READ_USERS')]
final readonly class GetUserAction
{
    /**
     * Constructs GetUserAction
     */
    public function __construct(private QueryBus $queryBus, private UserDirectoryResponder $responder)
    {
    }

    /**
     * Reads one safe User detail for the admitted directory reader
     */
    #[OpenApiOperation(
        'account_users_show',
        'Read User details',
        UserDirectoryResponder::class,
        [],
        ['userId'],
        origin: 'Configured HTTPS transport; Origin, if sent, must match'
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var UserView $user */
        $user = $this->queryBus->fetch(new GetUserById(UserId::fromString(CatalogInput::id($request, 'userId'))));
        $roleIds = $user->getRoleIds();
        if ($roleIds === []) {
            throw new LogicException('The stored User has no Role assignment.');
        }

        $roles = [];
        try {
            foreach ($roleIds as $roleId) {
                /** @var RoleView $role */
                $role = $this->queryBus->fetch(new GetRoleById($roleId));
                $roles[$roleId->toString()] = $role;
            }
        } catch (ResourceNotFound $error) {
            throw new LogicException('The assigned Role is unavailable.', previous: $error);
        }

        return $this->responder->respond($user, $roles);
    }
}
