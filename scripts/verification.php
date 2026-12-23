<?php

declare(strict_types=1);

use Fight\Tooling\Provider;
use Fight\Tooling\VerificationSelection;

require getenv('FIGHT_PHP_TOOLING').'/bootstrap.php';

Provider::require(1, ['verification-selection']);
$arguments = array_slice($argv, 1);
$hosted = ($arguments[0] ?? null) === '--ci';
if ($hosted) {
    array_shift($arguments);
}
if (count($arguments) !== ($hosted ? 2 : 1) || $arguments[0] === '' || str_starts_with($arguments[0], '-')) {
    fwrite(STDERR, "Usage: ./bin/verify BASE | ./bin/verify --ci BASE HEAD\n");
    exit(2);
}
[$base, $head] = [$arguments[0], $arguments[1] ?? null];
if ($hosted) {
    $statusArguments = ['status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none'];
    if (
        preg_match('/\A[0-9a-f]{40}\z/', $head) !== 1
        || VerificationSelection::commit('HEAD') !== $head
        || VerificationSelection::git($statusArguments) !== ''
    ) {
        fwrite(STDERR, "Hosted verification requires a clean checkout of the exact candidate SHA.\n");
        exit(1);
    }
}
$planningPaths = <<<'REGEX'
    ~\Aplanning/(?:
        ROADMAP\.md
        |epics/(?:README\.md|(?:archive/)?[0-9]{5}-EPIC\.md)
        |tickets/(?:BOARD\.md|README\.md|(?:archive/)?[0-9]{5}-TICKET\.md)
        |tasks/(?:README\.md|(?:archive/)?[0-9]{5}-TASK\.md)
        |wayfinder/(?:README\.md|(?:archive/)?[a-z0-9]+(?:-[a-z0-9]+)*-map\.md
            |(?:archive/)?tickets/WF-[0-9]{3}-[a-z0-9-]+\.md)
    )\z~x
    REGEX;
$planning = static fn (string $path): bool => preg_match($planningPaths, $path) === 1;
// Web and PHP share one owning gate; there is no separate partial application pass.
$selection = VerificationSelection::report(
    $base,
    $head,
    ['planning', 'application'],
    static fn (string $path): array => $planning($path) ? ['planning'] : ['planning', 'application'],
    $planning
);
fwrite(STDERR, json_encode($selection, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
if ($selection['comparison_base'] === null || $selection['candidate'] === null) {
    fwrite(
        STDERR,
        "Cannot check whitespace without a verified Git comparison. Provide the exact base and complete history.\n"
    );
    exit(1);
}
if (!VerificationSelection::whitespace($selection['comparison_base'], $selection['candidate'], !$hosted)) {
    fwrite(STDERR, "Whitespace check failed.\n");
    exit(1);
}
if ($hosted || $selection['planning_only']) {
    passthru($hosted ? './bin/planning-check >&2' : './bin/planning-check', $status);
    if ($status !== 0) {
        exit($status);
    }
    if ($hosted) {
        echo $selection['planning_only'] ? "application=false\n" : "application=true\n";
    }
    exit(0);
}
passthru('./bin/build', $status);
exit($status);
