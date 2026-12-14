<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Adapter\Persistence\Account\PostgresUserDirectory;
use App\Application\Account\CatalogReads;
use App\Application\Account\User\QueryHandler\GetDirectoryUserHandler;
use App\Application\Account\User\QueryHandler\ListDirectoryUsersHandler;
use App\Application\Account\User\UserDirectory;
use Doctrine\DBAL\Connection;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(
        UserDirectory::class,
        static fn (Container $container): UserDirectory => new PostgresUserDirectory($container->get(Connection::class))
    );
    $container->set(UserDirectoryResponder::class, static fn (Container $container): UserDirectoryResponder =>
        new UserDirectoryResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    foreach ([ListDirectoryUsersHandler::class, GetDirectoryUserHandler::class] as $handler) {
        $container->set($handler, static fn (Container $container): object => new $handler(
            $container->get(UserDirectory::class)
        ));
        $router->registerHandler($handler::queryRegistration(), $handler);
    }

    foreach ([ListUsersAction::class, GetUserAction::class] as $action) {
        $container->set($action, static fn (Container $container): object => new $action(
            $container->get(CatalogReads::class),
            $container->get(UserDirectoryResponder::class)
        ));
    }
};
