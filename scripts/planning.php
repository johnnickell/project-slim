<?php

declare(strict_types=1);

use App\Tooling\Planning\PlanningPortfolio;
use Fight\Tooling\PlanningCommand;
use Fight\Tooling\Provider;

require getenv('FIGHT_PHP_TOOLING').'/bootstrap.php';
require __DIR__.'/PlanningPortfolio.php';
require __DIR__.'/PlanningViews.php';

Provider::require(1, ['planning']);
exit(PlanningCommand::validate(
    array_slice($argv, 1),
    PlanningPortfolio::check(...),
    'Usage: ./bin/planning-check [--write]'
));
