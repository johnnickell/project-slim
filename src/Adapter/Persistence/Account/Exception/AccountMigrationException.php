<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account\Exception;

use RuntimeException;

/**
 * Class AccountMigrationException
 *
 * Carries an operator-safe account migration failure.
 */
final class AccountMigrationException extends RuntimeException
{
}
