<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

/**
 * Class Version00005
 *
 * Adds the Users directory permission and updates the trigger for future first-admin claims.
 */
final class Version00005 extends SqlMigration
{
    protected const string FILE = 'postgresql-users-directory.sql';
}
