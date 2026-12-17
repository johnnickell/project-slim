# Canonical quality gate

## Prepare explicitly, then verify

The host needs Python 3, a POSIX shell, Docker/Compose v2.20+, and `sha256sum` or `shasum`.
Run these commands from the root of your registered feature worktree to prepare its
[checkout-owned runtime](../../README.md#development-runtime):

```sh
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/composer validate --strict
./bin/composer check-platform-reqs
./bin/up --worktree "$PWD"
./bin/exec npm --prefix client ci --no-audit --no-fund
./bin/build
```

Use `./bin/up` only from the canonical main checkout. Without `--worktree`, it selects main even when run from a feature worktree.

`./bin/build` accepts `--force` to bypass application reuse. It never builds an image, starts services, installs/updates/audits dependencies,
refreshes planning, applies Rector fixes or formats source. Setup and maintenance are separate operations. Missing
Python, Docker, service, development tools, runtime or PCOV fail with prerequisite guidance; fix setup explicitly
and retry. Do not replace a failed coverage run with a non-coverage pass.

## Phase ownership and failures

The shell entrypoint resolves its own checkout and runs named **Planning** first on the **host**, using read-only
`./bin/planning-check`. This intentionally preserves TASK-00008's planning-before-Docker boundary. Neither Git
metadata nor the planning validator needs to be relocated into the container. Planning failure stops before Docker.

The wrapper then checks checkout/project ownership and requires the running `web` service. On a cache miss it
runs `npm --prefix client run build` inside `web` to type-check and bundle the workspace. The generated
`public/build/` directory is part of the gate's verified output. It then delegates through Compose exec to
`php scripts/build.php`; no container-side `bin/*` wrapper is invoked. The PHP orchestrator runs:

1. **PHP runtime** — the existing executable/runtime-security guard, followed by development-tool/PCOV prerequisites.
2. **PHP syntax** — all root PHP files and PHP under `bootstrap/`, `config/`, `public/`, `scripts/`, `src/`, `tests/`.
3. **Fight PHPCS** — the installed Common v1.4.0 public ruleset, explicitly referenced by `phpcs.xml`.
4. **PHPStan** — maximum level with PHP 8.5.14 semantics and no baseline/ignored errors.
5. **Deptrac** — class, function and file dependencies, with uncovered dependencies reported and failing.
6. **Rector dry-run** — PHP upgrade rules through PHP 8.5, never rewriting source.
7. **PHPUnit / coverage** — exactly one no-argument `scripts/test.php` execution; that runner consumes its own reports.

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

`.github/workflows/build.yml` explicitly prepares Python and the development lock, validates Composer/platform,
starts `web`, installs the committed npm lock inside it, then invokes the same `./bin/build`. It uploads available
non-executable coverage/test reports and
stops only the checkout-owned runtime, including on failure. Setup failures are not gate passes.

A local pass does **not** satisfy TASK-00009 AC-05, TICKET-00011 or EPIC-00001's required hosted proof. Actual hosted
execution on the selected lock remains required before TASK completion; independent review and authorized draft
publication may obtain it. No hosted result, PR publication, independent acceptance or merge is implied by this file.
Retired dependency matrices, receipts and no-dev certification remain retired.

Use [local tooling](LOCAL_TOOLING.md) for receipt reuse and `--force`; the phase list here describes the full miss/fresh path.
