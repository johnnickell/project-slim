<?php

declare(strict_types=1);

use Fight\Common\Adapter\Validation\ValidationExporter;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;

if ($argc !== 2 || !in_array($argv[1], ['export', 'check'], true)) {
    fwrite(STDERR, "Usage: php scripts/validations.php export|check\n");
    exit(2);
}

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = AppFactory::create(new ResponseFactory());
require $root.'/config/routes.php';
$actions = [];
foreach ($app->getRouteCollector()->getRoutes() as $route) {
    $callable = $route->getCallable();
    if (is_string($callable) && str_ends_with($callable, ':handle')) {
        $actions[] = substr($callable, 0, -strlen(':handle'));
    }
}

try {
    $directory = $root.'/config/validations';
    if ($argv[1] === 'export') {
        ValidationExporter::export(array_unique($actions), $directory);
    } else {
        ValidationExporter::check(array_unique($actions), $directory);
    }
} catch (RuntimeException $failure) {
    fwrite(STDERR, $failure->getMessage()."\n");
    exit(1);
}
