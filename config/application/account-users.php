<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Adapter\Persistence\Account\PostgresUserDirectoryReads;
use App\Application\Account\CatalogReads;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(PostgresUserDirectoryReads::class, static fn (Container $container): PostgresUserDirectoryReads =>
        new PostgresUserDirectoryReads($container->get(Connection::class)));
    $container->set(UserDirectoryResponder::class, static fn (Container $container): UserDirectoryResponder =>
        new UserDirectoryResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    $router->registerHandler(PostgresUserDirectoryReads::queryRegistration(), PostgresUserDirectoryReads::class);
    $router->registerHandler(GetUserById::class, PostgresUserDirectoryReads::class);

    foreach ([ListUsersAction::class, GetUserAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CatalogReads::class),
            $container->get(UserDirectoryResponder::class)
        ));
    }
};
