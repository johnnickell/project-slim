<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\User;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Application\Account\DirectoryUser;
use App\Domain\Account\User\Query\GetDirectoryUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Query\QueryBus;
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
        /** @var DirectoryUser $user */
        $user = $this->queryBus->fetch(
            new GetDirectoryUser(UserId::fromString(CatalogInput::id($request, 'userId')))
        );

        return $this->responder->respond($user);
    }
}
