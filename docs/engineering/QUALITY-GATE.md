# Canonical quality gate

## Prepare explicitly, then verify

The full gate needs the [managed Fight PHP tooling](LOCAL_TOOLING.md#offline-planning-and-verification-selection),
a POSIX shell and Docker/Compose. For planning-only changes,
`./bin/verify BASE` checks the comparison and runs offline without the application prerequisites.
Run these commands from the root of your registered feature worktree to prepare its
[checkout-owned runtime](../../docs/engineering/LOCAL_TOOLING.md):

```sh
./bin/exec composer validate --strict
./bin/exec composer check-platform-reqs
./bin/exec npm --prefix client ci --no-audit --no-fund
./bin/build
```

Start registered main with `./bin/up` or start a TASK with its [assigned project command](LOCAL_TOOLING.md#adopted-task-model).
Set `PROJECT_SLIM_TASK` to the assigned ID for those app commands on a TASK. Install the npm lock only on first setup
or after it changes.

`./bin/build` takes no arguments and runs the applicable checks fresh. It never builds an image, starts services,
installs, updates or audits dependencies, refreshes planning, applies Rector fixes or formats source. If Docker,
`web`, development tools or PCOV are missing, fix the prerequisite explicitly. Do not replace a failed coverage
run with a non-coverage pass.

## Phase ownership and failures

The shell entrypoint resolves its own checkout and runs named **Planning** first on the **host**, using read-only
`./bin/planning-check`. This intentionally preserves TASK-00008's planning-before-Docker boundary. Neither Git
metadata nor the planning validator needs to be relocated into the container. Planning failure stops before Docker.

The application phase uses the selected checkout's running `web` service. It runs
`npm --prefix client run build` to type-check and bundle the workspace into `public/build/`. It then delegates through Compose exec to
`php scripts/build.php`; no container-side `bin/*` wrapper is invoked. The PHP orchestrator runs:

1. **PHP runtime** — the existing executable/runtime-security guard, followed by development-tool/PCOV prerequisites.
2. **PHP syntax** — all root PHP files and PHP under `bootstrap/`, `config/`, `public/`, `scripts/`, `src/`, `tests/`.
3. **Public form metadata** — read-only check of the shipped form files against the named Action declarations.
4. **Fight PHPCS** — the installed Common public ruleset, explicitly referenced by `phpcs.xml`.
5. **PHPStan** — maximum level with PHP 8.5.14 semantics and no baseline/ignored errors.
6. **Deptrac** — class, function and file dependencies, with uncovered dependencies reported and failing.
7. **Rector dry-run** — PHP upgrade rules through PHP 8.5, never rewriting source.
8. **PHPUnit / coverage** — exactly one no-argument `scripts/test.php` execution; that runner consumes its own reports.

When a named form's public declaration changes, run `./bin/exec php scripts/validations.php export`
with the selected runtime. Commit the complete `config/validations/` directory with the Action changes.
The files ship outside `public/`; the gate checks for missing, stale or extra files without rewriting them.

Every subprocess inherits stdout/stderr. The first failed phase stops subsequent phases and preserves its positive
exit status (start/signal failures become nonzero). Warnings are not filtered. PHPCS warnings fail; PHPUnit warnings
and risky tests fail under `phpunit.xml`. Skips and coverage gaps remain visible. Generated reports/caches live under
ignored `var/`; PHPUnit also writes its ignored result cache. Concurrent gates in the same checkout share these
outputs: serialize them, or use separate checkout-owned runtimes.

## Scan scope and limits

PHPCS, PHPStan and Rector inspect **`src/` PHP**. PHPCS additionally checks `scripts/build.php`, `deptrac.php` and
`rector.php`, and ignores suppression annotations. This does not establish formatter coverage of composition,
legacy tooling or tests. The [PHP standard checks](PHP-STANDARD.md#repeatable-checks) show how to inspect all maintained
PHP without introducing a second gate.

Deptrac scans `src/`, `config/`, `bootstrap/` and `public/`. Application can use PSR interfaces, not framework
infrastructure or concrete PSR types. It can use Fight Common and AccessControl Domain/Application, but not
AccessControl adapters. The composition root may know all configured layers. PHP internals are allowed; uncovered
dependencies fail rather than fall into a catch-all layer. Deptrac's file emitter includes top-level composition
references. It does not analyze supplier implementation inside `vendor/` or prove semantic ownership, appropriate
service location or authoritative permission checks. See the [boundary walkthrough](PHP-STANDARD.md#dependency-probe).
Slim has owned Application code but no owned Domain code.

Coverage currently uses the [single-run reporter and denominator](TESTING.md#denominator-and-interpretation).
It does not yet enforce the required 100% Unit-only line threshold per class. Domain is N/A while absent;
any Application or Adapter Unit gap remains an unmet requirement even if the combined gate passes. Reports are
`var/coverage/full/{junit.xml,clover.xml,coverage.php,summary.json}`. Never execute an uploaded PHP coverage artifact.

## Qualified development tools

TASK-00009 selected these stable releases from public Composer metadata and directly ran them on the PHP 8.5.12
runtime and retained Common v1.4.0 / AccessControl v0.8.0 graph:

| Tool | Locked release | Contract used |
| --- | --- | --- |
| PHP_CodeSniffer | 4.0.4 | Common's published consumer ruleset workflow; warnings fail |
| Slevomat coding standard | 8.31.1 | Requires PHPCS `^4.0.4`; explicit standard loading |
| PHPStan | 2.3.2 | `analyse`, max level, PHP 80512 |
| Deptrac | 4.7.2 | PHP configuration API, class/function/file emitters, fail-on-uncovered |
| Rector | 2.7.0 | `RectorConfig::configure()`, `withPhpSets(php85: true)`, dry-run |
| PHPUnit / PCOV | 10.5.64 / 1.0.12 | Retained runner and image; one suite execution |

All existing lock entries are unchanged; 17 development packages are added. Slevomat's transitive Composer installer
plugin is explicitly disabled: the consumer ruleset loads standards directly, with no plugin execution required.
The two adapter type summaries were mechanically aligned to the released Fight grammar; their behavior is unchanged.
Future tool/lock upgrades require explicit maintenance and fresh qualification, not a build phase.

## Focused checks and hosted evidence

`./bin/phpunit [ARG ...]` remains focused test iteration, not a substitute for the full gate. For tool iteration use:

```sh
./bin/exec vendor/bin/phpcs --standard=phpcs.xml -s
./bin/exec vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress
./bin/exec vendor/bin/deptrac analyse --config-file=deptrac.php --no-progress --report-uncovered --fail-on-uncovered --formatter=table
./bin/exec vendor/bin/rector process --config=rector.php --dry-run --no-progress-bar
```

`.github/workflows/build.yml` keeps the `build` job. It uses the approved shared setup action and exact pilot kit
in independent mode: each attempt verifies a fresh runner, not earlier durable effects. The job checks the
verified candidate's whitespace and uses the same selector as local comparisons. A planning-only result runs
without Python setup, Docker preparation, dependency installation, ingress, artifact upload or runtime cleanup.
For mixed and other changes, the selector checks planning before Docker. On the ephemeral hosted runner,
explicit native Compose builds `web`, runs the Composer one-shot and starts the job's own services. The job
validates Composer and the installed platform requirements in `web`, installs the npm lock there and runs the
same private application phase as `./bin/build`. It uploads available non-executable reports and removes only
its job stack after preparation
was attempted. Setup failures are not passes.

A local pass does **not** satisfy TASK-00009 AC-05, TICKET-00011 or EPIC-00001's required hosted proof. Actual hosted
execution on the selected lock remains required before TASK completion; independent review and authorized draft
publication may obtain it. No hosted result, PR publication, independent acceptance or merge is implied by this file.
Retired dependency matrices, receipts and no-dev certification remain retired.

Use [local tooling](LOCAL_TOOLING.md#detached-task-build) to capture the output of a long local gate.
