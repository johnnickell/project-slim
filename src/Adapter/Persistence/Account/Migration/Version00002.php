<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

/**
 * Class Version00002
 *
 * Creates the Role and Permission catalog.
 */
final class Version00002 extends SqlMigration
{
    protected const string FILE = 'postgresql-catalog.sql';
}
