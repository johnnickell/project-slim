<?php

declare(strict_types=1);

namespace App\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Domain\Account\User\Query\GetDirectoryUser;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use LogicException;

/**
 * Class GetDirectoryUserHandler
 */
final readonly class GetDirectoryUserHandler implements QueryHandler
{
    /**
     * Constructs GetDirectoryUserHandler
     */
    public function __construct(private UserRepository $userRepository, private RoleRepository $roleRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetDirectoryUser::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): DirectoryUser
    {
        $query = $queryMessage->payload();
        if (!$query instanceof GetDirectoryUser) {
            throw new LogicException('Unsupported User directory query.');
        }

        $user = $this->userRepository->getById($query->userId) ?? throw new ResourceNotFound();
        $roleId = $user->getRoleIds()[0] ?? throw new LogicException('The stored User has no Role assignment.');
        $role = $this->roleRepository->getById($roleId) ?? throw new LogicException('The assigned Role is missing.');

        return DirectoryUser::fromUserAndRole($user, $role);
    }
}
