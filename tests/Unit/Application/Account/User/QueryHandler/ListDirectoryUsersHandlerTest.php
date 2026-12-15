<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\QueryHandler\ListDirectoryUsersHandler;
use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class ListDirectoryUsersHandlerTest
 */
final class ListDirectoryUsersHandlerTest extends TestCase
{
    /**
     * Maps the ordered page and resolves a shared Role only once
     */
    public function testProjectsUsersInPageOrderWithTheOriginalTotal(): void
    {
        $pagination = Pagination::strict(2, 2, ['ID' => 'DESC']);
        $date = new DateTimeImmutable('2025-06-07T08:09:10+00:00');
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_READER'), [], $date);
        $first = User::invite(UserId::generate(), EmailAddress::fromString('first@example.test'), $date);
        $second = User::invite(UserId::generate(), EmailAddress::fromString('second@example.test'), $date);
        $first->assignRole($role->getId(), $date);
        $second->assignRole($role->getId(), $date);
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::once())->method('getAll')->with($pagination)->willReturn(
            ResultSet::strict(2, 2, 7, ArrayList::of(User::class)->replace([$second, $first]))
        );
        $roleRepository = $this->createMock(RoleRepository::class);
        $roleRepository->expects(self::once())->method('getById')->with($role->getId())->willReturn($role);

        $queryType = ListDirectoryUsersHandler::queryRegistration();
        $page = new ListDirectoryUsersHandler($userRepository, $roleRepository)->handle(
            QueryMessage::create(new $queryType($pagination))
        );

        self::assertSame([2, 2, 7], [$page->page(), $page->perPage(), $page->totalRecords()]);
        self::assertSame(['second@example.test', 'first@example.test'], array_map(
            static fn (DirectoryUser $user): string => $user->canonicalEmail,
            $page->records()->toArray()
        ));
    }

    /**
     * Rejects misrouted queries without reading storage
     */
    public function testRejectsTheDetailQuery(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::never())->method('getAll');

        $this->expectException(LogicException::class);
        new ListDirectoryUsersHandler($userRepository, $this->createStub(RoleRepository::class))->handle(
            QueryMessage::create(new GetDirectoryUser(UserId::generate()))
        );
    }
}
