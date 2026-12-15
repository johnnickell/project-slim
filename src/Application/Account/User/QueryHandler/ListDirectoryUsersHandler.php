<?php

declare(strict_types=1);

namespace App\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class ListDirectoryUsersHandler
 */
final readonly class ListDirectoryUsersHandler implements QueryHandler
{
    /**
     * Constructs ListDirectoryUsersHandler
     */
    public function __construct(private UserRepository $userRepository, private RoleRepository $roleRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ListDirectoryUsers::class;
    }

    /**
     * Lists directory Users with the matching total
     *
     * @return ResultSet<DirectoryUser>
     */
    public function handle(QueryMessage $queryMessage): ResultSet
    {
        $query = $queryMessage->payload();
        if (!$query instanceof ListDirectoryUsers) {
            throw new LogicException('Unsupported User directory query.');
        }

        $page = $this->userRepository->getAll($query->pagination);
        /** @var ArrayList<DirectoryUser> $records */
        $records = ArrayList::of(DirectoryUser::class);
        $roles = [];
        foreach ($page as $user) {
            $roleId = $user->getRoleIds()[0] ?? throw new LogicException('The stored User has no Role assignment.');
            $roleKey = $roleId->toString();
            $role = $roles[$roleKey] ??= $this->roleRepository->getById($roleId);
            $records->add(DirectoryUser::fromUserAndRole(
                $user,
                $role ?? throw new LogicException('The assigned Role is missing.')
            ));
        }

        return ResultSet::strict($page->page(), $page->perPage(), $page->totalRecords(), $records);
    }
}
