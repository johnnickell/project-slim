<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Fight\Common\Adapter\Persistence\Doctrine\DoctrineTransactionalUnitOfWork;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountDatabase::class, static fn (Container $c): AccountDatabase =>
        AccountDatabase::configured($c['app.database_url']));
    $container->set(Connection::class, static fn (Container $c): Connection => $c->get(AccountDatabase::class)->open());
    $container->set(PostgresAccountUnitOfWork::class, static fn (Container $c): PostgresAccountUnitOfWork =>
        new PostgresAccountUnitOfWork($c->get(Connection::class)));
    $container->set(EntityManagerInterface::class, static function (Container $container): EntityManagerInterface {
        $configuration = ORMSetup::createAttributeMetadataConfiguration([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($container->get(Connection::class), $configuration);
    });
    $container->set(TransactionalUnitOfWork::class, static function (Container $container): TransactionalUnitOfWork {
        return new DoctrineTransactionalUnitOfWork($container->get(EntityManagerInterface::class));
    });
};
