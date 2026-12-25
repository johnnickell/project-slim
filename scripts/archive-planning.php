<?php

declare(strict_types=1);

use App\Tooling\Planning\PlanningArchive;
use Fight\Tooling\PlanningCommand;
use Fight\Tooling\Provider;

require getenv('FIGHT_PHP_TOOLING').'/bootstrap.php';
require __DIR__.'/PlanningPortfolio.php';
require __DIR__.'/PlanningViews.php';
require __DIR__.'/PlanningArchive.php';

Provider::require(1, ['planning', 'archive']);
$usage = 'Usage: ./bin/archive-planning tasks|tickets|epics|wayfinder SELECTOR... [--apply --confirm DIGEST]';
$arguments = [];
$confirmation = null;
for ($index = 1; $index < count($argv); $index++) {
    $argument = $argv[$index];
    if ($argument === '--confirm' && $confirmation === null && isset($argv[$index + 1])) {
        $confirmation = $argv[++$index];
    } elseif (str_starts_with($argument, '-') && !in_array($argument, ['--apply', '--help', '-h'], true)) {
        fwrite(STDERR, "$usage\nUnsupported argument: $argument\n");
        exit(2);
    } else {
        $arguments[] = $argument;
    }
}
exit(PlanningCommand::archive(
    $arguments,
    static fn (string $mode, array $selectors, bool $apply): int =>
        PlanningArchive::run($mode, $selectors, $apply, $confirmation),
    $usage
));
