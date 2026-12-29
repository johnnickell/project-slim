<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Migration;

/**
 * Class Version00004
 *
 * Adds storage for Role audit evidence.
 */
final class Version00004 extends SqlMigration
{
    protected const string FILE = 'postgresql-role-audit.sql';
}
