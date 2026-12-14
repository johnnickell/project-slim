<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\QueryHandler\GetDirectoryUserHandler;
use App\Application\Account\User\UserDirectory;
use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class GetDirectoryUserHandlerTest
 */
final class GetDirectoryUserHandlerTest extends TestCase
{
    /**
     * Returns the view for the requested User
     */
    public function testReturnsTheRequestedUser(): void
    {
        $userId = UserId::fromString('07000000-0000-4000-8000-000000000001');
        $date = new DateTimeImmutable('2025-06-07T08:09:10+00:00');
        $user = new DirectoryUser(
            $userId,
            'directory@example.test',
            UserState::DISABLED,
            RoleName::fromString('ROLE_READER'),
            false,
            $date,
            $date
        );
        $userDirectory = $this->createMock(UserDirectory::class);
        $userDirectory->expects(self::once())->method('find')->with($userId)->willReturn($user);

        $queryType = GetDirectoryUserHandler::queryRegistration();
        $result = new GetDirectoryUserHandler($userDirectory)->handle(QueryMessage::create(new $queryType($userId)));

        self::assertSame($user, $result);
    }

    /**
     * Converts an absent directory row into the shared not-found outcome
     */
    public function testMissingUserIsNotFound(): void
    {
        $userDirectory = $this->createStub(UserDirectory::class);
        $userDirectory->method('find')->willReturn(null);
        $userId = UserId::fromString('07000000-0000-4000-8000-000000000001');

        $this->expectException(ResourceNotFound::class);
        new GetDirectoryUserHandler($userDirectory)->handle(QueryMessage::create(new GetDirectoryUser($userId)));
    }

    /**
     * Rejects misrouted queries without reading storage
     */
    public function testRejectsTheListQuery(): void
    {
        $userDirectory = $this->createMock(UserDirectory::class);
        $userDirectory->expects(self::never())->method('find');

        $this->expectException(LogicException::class);
        new GetDirectoryUserHandler($userDirectory)->handle(
            QueryMessage::create(new ListDirectoryUsers(Pagination::strict()))
        );
    }
}
