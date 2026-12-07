<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use Fight\Common\Application\Service\Container;

$import = PHP_SAPI === 'cli' && $argc === 5 && $argv[2] === '--import-sqlite';
if (PHP_SAPI !== 'cli' || ($argc !== 2 && !$import)) {
    fwrite(STDERR, "Usage: ./bin/exec php scripts/prepare-account.php https://your-preview-host"
        ." [--import-sqlite /account.snapshot /admission.snapshot]\n");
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
    if ($import) {
        if (AccountSettings::open($directory)->origin !== AccountSettings::httpsOrigin($argv[1])) {
            throw new RuntimeException('Import requires the original account origin and private settings.');
        }
        LegacySqliteImport::run($database, $argv[3], $argv[4]);
    } else {
        AccountSettings::prepare($directory, $argv[1]);
        $database->prepare();
    }
    fwrite(STDOUT, $import ? "SQLite snapshots imported into PostgreSQL.\n" : "Private account settings and PostgreSQL storage are ready.\n");
} catch (Throwable) {
    fwrite(STDERR, $import
        ? "Account import failed. Keep the SQLite snapshots; check the original private settings and origin, version 3 SQLite account and admission snapshots, and an unprepared PostgreSQL destination.\n"
        : "Account preparation failed. Check DATABASE_URL, the exact HTTPS origin, private directory permissions and schema.\n");
    exit(1);
}
