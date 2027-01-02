<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\Exception\AccountMigrationException;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use Fight\Common\Application\Service\Container;

$import = PHP_SAPI === 'cli' && $argc === 5 && $argv[2] === '--import-sqlite';
$baseline = PHP_SAPI === 'cli' && $argc === 3 && $argv[2] === '--baseline';
if (PHP_SAPI !== 'cli' || ($argc !== 2 && !$import && !$baseline)) {
    $usage = 'Usage: ./bin/exec php scripts/prepare-account.php https://your-preview-host';
    fwrite(STDERR, $usage." [--baseline | --import-sqlite /account.snapshot /admission.snapshot]\n");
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
    if ($import || $baseline) {
        if (AccountSettings::open($directory)->origin() !== AccountSettings::httpsOrigin($argv[1])) {
            throw new RuntimeException('Use the original account origin and private settings.');
        }
    } else {
        AccountSettings::prepare($directory, $argv[1]);
    }

    if ($import) {
        LegacySqliteImport::run($database, $argv[3], $argv[4]);
        fwrite(STDOUT, "SQLite snapshots imported into PostgreSQL.\n");
    } else {
        $database->prepare(baseline: $baseline);
        $message = $baseline ? 'Verified schema and adopted Doctrine history.' : 'Account storage is ready.';
        fwrite(STDOUT, $message."\n");
    }
} catch (AccountMigrationException $failure) {
    fwrite(STDERR, $failure->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    if ($import) {
        fwrite(STDERR, "Import failed. Keep the snapshots; check settings, origin, snapshots and destination.\n");
    } else {
        fwrite(STDERR, "Preparation failed. Check DATABASE_URL, the HTTPS origin and private settings.\n");
    }
    exit(1);
}
