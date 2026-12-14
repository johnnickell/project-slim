<?php

declare(strict_types=1);

namespace App\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\UserDirectory;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use Fight\Common\Application\Messaging\Query\QueryHandler;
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
    public function __construct(private UserDirectory $userDirectory)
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

        return $this->userDirectory->page($query->pagination);
    }
}
