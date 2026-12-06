<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\SqliteFirstAdminInvitation;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: ./bin/exec php scripts/invite-first-admin.php first-admin@example.test\n");
    exit(2);
}

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '0');

try {
    if (strlen($argv[1]) > 254 || str_contains($argv[1], '"') || filter_var($argv[1], FILTER_VALIDATE_EMAIL) === false) {
        fwrite(STDERR, "Enter a regular mailbox address, such as first-admin@example.test.\n");
        exit(2);
    }

    /** @var Container $container */
    $container = require $root.'/config/services.php';
    $status = $container->get(SqliteFirstAdminInvitation::class)->invite(EmailAddress::fromString($argv[1]));
    if ($status === CredentialDeliveryStatus::DELIVERED) {
        fwrite(STDOUT, "First administrator invitation was captured privately under var/account/mail/.\n");
        exit(0);
    }

    fwrite(STDERR, "Invitation was not delivered. Retry the same address when delivery is due.\n");
} catch (StateConflict) {
    fwrite(STDERR, "First administrator setup is already claimed or the delivery changed.\n");
} catch (Throwable) {
    fwrite(STDERR, "First administrator setup or delivery failed. Check local preparation; retry only the same address.\n");
}

exit(1);
