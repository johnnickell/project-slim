<?php

declare(strict_types=1);

namespace App\Application\Account\User\QueryHandler;

use App\Application\Account\DirectoryUser;
use App\Application\Account\User\UserDirectory;
use App\Domain\Account\User\Query\GetDirectoryUser;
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
    public function __construct(private UserDirectory $userDirectory)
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

        return $this->userDirectory->find($query->userId) ?? throw new ResourceNotFound();
    }
}
