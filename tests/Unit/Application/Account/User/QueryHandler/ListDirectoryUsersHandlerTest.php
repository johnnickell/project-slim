<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\QueryHandler\ListDirectoryUsersHandler;
use App\Application\Account\User\UserDirectory;
use App\Domain\Account\User\Query\GetDirectoryUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class ListDirectoryUsersHandlerTest
 */
final class ListDirectoryUsersHandlerTest extends TestCase
{
    /**
     * Returns the requested page and preserves its total
     */
    public function testReturnsTheRequestedPage(): void
    {
        $pagination = Pagination::strict(2, 5, ['ID' => 'DESC']);
        $page = ResultSet::strict(2, 5, 1, ArrayList::of(DirectoryUser::class));
        $userDirectory = $this->createMock(UserDirectory::class);
        $userDirectory->expects(self::once())->method('page')->with($pagination)->willReturn($page);

        $queryType = ListDirectoryUsersHandler::queryRegistration();
        $result = new ListDirectoryUsersHandler($userDirectory)->handle(
            QueryMessage::create(new $queryType($pagination))
        );

        self::assertSame($page, $result);
    }

    /**
     * Rejects misrouted queries without reading storage
     */
    public function testRejectsTheDetailQuery(): void
    {
        $userDirectory = $this->createMock(UserDirectory::class);
        $userDirectory->expects(self::never())->method('page');
        $userId = UserId::fromString('07000000-0000-4000-8000-000000000001');

        $this->expectException(LogicException::class);
        new ListDirectoryUsersHandler($userDirectory)->handle(QueryMessage::create(new GetDirectoryUser($userId)));
    }
}
