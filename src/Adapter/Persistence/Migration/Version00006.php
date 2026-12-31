<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Migration;

/**
 * Class Version00006
 *
 * Names the existing audit store for all account writes that require evidence.
 */
final class Version00006 extends SqlMigration
{
    protected const string FILE = 'postgresql-account-audit.sql';
}
