<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Migration;

/**
 * Class Version00007
 *
 * Stores the bootstrap record and its two managed Role assignments.
 */
final class Version00007 extends SqlMigration
{
    protected const string FILE = 'postgresql-bootstrap.sql';
}
