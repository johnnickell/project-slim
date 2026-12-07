<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use Fight\Common\Application\Service\Container;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: ./bin/exec php scripts/prepare-account.php https://your-preview-host\n");
    exit(2);
}

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '0');

try {
    /** @var Container $container */
    $container = require $root.'/config/services.php';
    $database = $container->get(AccountDatabase::class);
    $directory = AccountSettings::privateDirectory($container['account.private_dir']);
    AccountSettings::prepare($directory, $argv[1]);
    $database->prepare($root.'/migrations/001-account-sessions.sql');
    SqliteLoginThrottle::prepare($directory.'/admission.sqlite');
    clearstatcache(true);
    AccountDatabase::configured($container['account.database_url'], $directory, requirePrepared: true);
    fwrite(STDOUT, "Private account settings and SQLite storage are ready.\n");
} catch (Throwable) {
    fwrite(STDERR, "Account preparation failed. Check DATABASE_URL, the exact HTTPS origin, private directory permissions and schema.\n");
    exit(1);
}
