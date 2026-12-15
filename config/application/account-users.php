<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Adapter\Persistence\Account\PostgresUsers;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\GetUserByIdHandler;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\ListUsersHandler;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(UserDirectoryResponder::class, static fn (Container $container): UserDirectoryResponder =>
        new UserDirectoryResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    foreach ([ListUsersHandler::class, GetUserByIdHandler::class] as $handler) {
        $container->set($handler, static fn (Container $container): object => new $handler(
            $container->get(PostgresUsers::class)
        ));
        $router->registerHandler($handler::queryRegistration(), $handler);
    }

    foreach ([ListUsersAction::class, GetUserAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(QueryBus::class),
            $container->get(UserDirectoryResponder::class)
        ));
    }
};
