<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Adapter\Persistence\Account\PostgresUserDirectoryQueryHandler;
use App\Application\Account\CatalogReads;
use App\Application\Account\GetDirectoryUser;
use Doctrine\DBAL\Connection;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(
        PostgresUserDirectoryQueryHandler::class,
        static fn (Container $container): PostgresUserDirectoryQueryHandler =>
            new PostgresUserDirectoryQueryHandler($container->get(Connection::class))
    );
    $container->set(UserDirectoryResponder::class, static fn (Container $container): UserDirectoryResponder =>
        new UserDirectoryResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    $router->registerHandler(
        PostgresUserDirectoryQueryHandler::queryRegistration(),
        PostgresUserDirectoryQueryHandler::class
    );
    $router->registerHandler(GetDirectoryUser::class, PostgresUserDirectoryQueryHandler::class);

    foreach ([ListUsersAction::class, GetUserAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CatalogReads::class),
            $container->get(UserDirectoryResponder::class)
        ));
    }
};
