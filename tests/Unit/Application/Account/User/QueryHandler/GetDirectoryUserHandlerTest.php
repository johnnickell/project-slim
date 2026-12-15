<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\QueryHandler\GetDirectoryUserHandler;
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
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class GetDirectoryUserHandlerTest
 */
final class GetDirectoryUserHandlerTest extends TestCase
{
    /**
     * Returns the safe User and assigned Role fields
     */
    public function testReturnsTheRequestedUser(): void
    {
        $userId = UserId::generate();
        $date = new DateTimeImmutable('2025-06-07T08:09:10+00:00');
        $user = User::invite($userId, EmailAddress::fromString('Directory@example.test'), $date);
        $role = Role::defineManaged(RoleId::generate(), RoleName::fromString('ROLE_READER'), [], $date);
        $changedAt = $date->modify('+1 day');
        $user->assignRole($role->getId(), $changedAt);
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::once())->method('getById')->with($userId)->willReturn($user);
        $roleRepository = $this->createMock(RoleRepository::class);
        $roleRepository->expects(self::once())->method('getById')->with($role->getId())->willReturn($role);

        $queryType = GetDirectoryUserHandler::queryRegistration();
        $result = new GetDirectoryUserHandler($userRepository, $roleRepository)->handle(
            QueryMessage::create(new $queryType($userId))
        );

        self::assertEquals(new DirectoryUser(
            $userId,
            'directory@example.test',
            UserState::PENDING_ACTIVATION,
            RoleName::fromString('ROLE_READER'),
            true,
            $date,
            $changedAt
        ), $result);
    }

    /**
     * Converts only an absent User into the shared not-found outcome
     */
    public function testMissingUserIsNotFound(): void
    {
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('getById')->willReturn(null);

        $this->expectException(ResourceNotFound::class);
        new GetDirectoryUserHandler($userRepository, $this->createStub(RoleRepository::class))->handle(
            QueryMessage::create(new GetDirectoryUser(UserId::generate()))
        );
    }

    /**
     * Fails closed when a present User has no resolvable Role
     */
    #[DataProvider('brokenAssignments')]
    public function testBrokenAssignmentIsNotNotFound(bool $hasAssignment, string $message): void
    {
        $date = new DateTimeImmutable('2025-06-07T08:09:10+00:00');
        $user = User::invite(UserId::generate(), EmailAddress::fromString('directory@example.test'), $date);
        if ($hasAssignment) {
            $user->assignRole(RoleId::generate(), $date);
        }
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('getById')->willReturn($user);
        $roleRepository = $this->createStub(RoleRepository::class);
        $roleRepository->method('getById')->willReturn(null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        new GetDirectoryUserHandler($userRepository, $roleRepository)->handle(
            QueryMessage::create(new GetDirectoryUser($user->getId()))
        );
    }

    /**
     * Supplies each inconsistent assignment outcome
     *
     * @return iterable<string, array{bool, string}>
     */
    public static function brokenAssignments(): iterable
    {
        yield 'no assignment' => [false, 'The stored User has no Role assignment.'];
        yield 'no Role' => [true, 'The assigned Role is missing.'];
    }

    /**
     * Rejects misrouted queries without reading storage
     */
    public function testRejectsTheListQuery(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::never())->method('getById');

        $this->expectException(LogicException::class);
        new GetDirectoryUserHandler($userRepository, $this->createStub(RoleRepository::class))->handle(
            QueryMessage::create(new ListDirectoryUsers(Pagination::strict()))
        );
    }
}
