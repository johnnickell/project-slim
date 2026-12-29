<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

/**
 * Class Version00003
 *
 * Adds storage for custom Roles and explicit Role write grants.
 */
final class Version00003 extends SqlMigration
{
    protected const string FILE = 'postgresql-custom-roles.sql';
}
