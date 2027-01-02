<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;

/**
 * Class PostgresMigrations
 *
 * Registers Slim's ordered PostgreSQL migrations and shared Doctrine history.
 */
final class PostgresMigrations
{
    public const string HISTORY = 'doctrine_migration_versions';
    public const array VERSIONS = [
        Version00001::class, Version00002::class, Version00003::class,
        Version00004::class, Version00005::class, Version00006::class, Version00007::class, Version00008::class
    ];

    /**
     * Builds the Doctrine migration factory for the selected connection
     */
    public static function forConnection(Connection $connection): DependencyFactory
    {
        $configuration = new ConfigurationArray([
            'migrations'     => self::VERSIONS,
            'table_storage'  => ['table_name' => self::HISTORY],
            'all_or_nothing' => true
        ]);

        return DependencyFactory::fromConnection($configuration, new ExistingConnection($connection));
    }
}
