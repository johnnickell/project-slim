<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Adapter\Persistence\Account\PostgresDirectorySnapshot;
use App\Adapter\Persistence\Account\PostgresRoleRepository;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Application\Account\User\QueryHandler\GetDirectoryUserHandler;
use App\Application\Account\User\QueryHandler\ListDirectoryUsersHandler;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Messaging\Query\QueryPipeline;
use Fight\Common\Adapter\Messaging\Query\Routing\ServiceAwareQueryRouter;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    /** @var QueryPipeline $pipeline */
    $pipeline = $container->get('messaging.query.bus');
    $pipeline->addFilter(new PostgresDirectorySnapshot(static fn (): Connection => $container->get(Connection::class)));
    $container->set(UserRepository::class, static fn (Container $container): UserRepository =>
        $container->get(PostgresUsers::class));
    $container->set(RoleRepository::class, static fn (Container $container): RoleRepository =>
        $container->get(PostgresRoleRepository::class));
    $container->set(UserDirectoryResponder::class, static fn (Container $container): UserDirectoryResponder =>
        new UserDirectoryResponder($container->get(AccountResponder::class)));

    /** @var ServiceAwareQueryRouter $router */
    $router = $container->get('messaging.query.router');
    foreach ([ListDirectoryUsersHandler::class, GetDirectoryUserHandler::class] as $handler) {
        $container->set($handler, static fn (Container $container): object => new $handler(
            $container->get(UserRepository::class),
            $container->get(RoleRepository::class)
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
