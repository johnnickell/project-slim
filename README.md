# Fight Slim Starter

Project Slim is a starter for Fight libraries with a responsive React workspace, a theme switcher and local
development commands. The loopback workspace needs no account. On prepared HTTPS, you can
[configure account storage, invite the first administrator and sign in](docs/engineering/LOCAL_ACCOUNT.md).
Use checkout-owned storage and private mail capture for local verification. A user with `READ_USERS` can browse
[the read-only Users directory](docs/engineering/LOCAL_ACCOUNT.md#users-directory) and open safe user details.

The directory does not offer account administration actions or invitation recovery. Production rollout, releases,
tags, Packagist publication, template enablement and create-project distribution are outside this slice.

Verification uses the committed `composer.lock` and retained application/integration tests. Framework-support
receipts, lowest/latest certification lanes, upstream receipt readers and separate no-dev certification are
retired. A green build verifies this application on its selected lock; it makes no broader package-support claim.
Dependency upgrades remain explicit work. The [released baseline](docs/engineering/DEPENDENCIES.md) records the
selected package identities, contract notes and historical maintenance.

The [ownership ADR](planning/adr/0001-application-ownership-and-orchestration.md),
[engineering standards](docs/engineering/STANDARDS.md) and [shared Pi workflow binding](docs/engineering/WORKFLOWS.md)
adopt the reusable Agent OS foundation without copying its domain. Container modules now follow its sorted callable
contract. Planning views refresh explicitly
with `./bin/planning-check --write`; default `./bin/planning-check` and the build reject drift without writing or
hosted access. [Land closeout](planning/CONVENTIONS.md#publication-closeout) owns accepted TASK/current-doc
closure, exact live PR validation and eligible owned local Git/Docker/storage retirement. Human merge remains
separate, without a tracked pending-merge queue or recurring post-merge planning chore; historical evidence stays.
The [TASK Board](planning/tickets/BOARD.md) is the sole execution view. New-only archive tooling requires a separately
requested, reviewed dry run and explicit apply; TASK-00002 performs no archives and does not dynamically verify apply.
TASK-00007 supplies isolation for the existing development service only. TASK-00008 supplies behavior-focused suites
and single-run, separately attributed line coverage; see [testing](docs/engineering/TESTING.md). TASK-00009 adds the
[running-service quality gate](docs/engineering/QUALITY-GATE.md); implementation A is independently accepted and
QA-passed with hosted evidence. Its metadata-only closeout B passed final delivery CI and PR #20 is merged;
[TASK-00009](planning/tasks/00009-TASK.md#post-merge-reconciliation--pr-20) retains the distinct acceptance and delivery provenance.
The starter uses Common's safe error presentation with Slim's input and routing classification. See the
[HTTP contract](docs/engineering/HTTP.md) for the public responses and compatibility changes.

## Development runtime

Use [local tooling](docs/engineering/LOCAL_TOOLING.md) for the owning command contract, explicit main/worktree
selection, dynamic loopback ports and guarded teardown. `web` is still the only application service. A one-shot `php_dependencies` service prepares its PHP dependencies. No ingress enrollment, TLS or production-readiness claim
is introduced. Each checkout owns its PHP and npm dependencies, generated frontend and coverage. Node and npm
are supplied by the `web` image; the host needs no npm installation.

From registered main, use `./bin/up`. For an isolated TASK, start it through its
[selected project command](docs/engineering/LOCAL_TOOLING.md#adopted-task-model) and set `PROJECT_SLIM_TASK`
to the assigned ID for the application commands below. Resume existing runtimes on their original installation.

```sh
./bin/exec npm --prefix client ci --no-audit --no-fund  # First setup or changed lock only
./bin/build                                         # Verify frontend and PHP
./bin/runtime status                                # Find the selected Compose project
```

Use the exact HTTPS URL returned by `up`, or [look up the published loopback port](docs/engineering/LOCAL_TOOLING.md#local-qa-and-shared-https).
Use the owning `stop` to pause; `./bin/down` is main teardown, not a pause or an isolated retirement command.
`./bin/build` checks planning, builds the frontend from `client/`, then runs the PHP checks and one PHPUnit
coverage run. Each invocation runs these checks fresh. No dependency installation, update or source fix is implicit.
Install the npm lock on first setup or after it changes; rerun `./bin/build` after editing frontend source. See the
[quality-gate contract](docs/engineering/QUALITY-GATE.md) and
[reports, denominator and test dispositions](docs/engineering/TESTING.md).

## PHP runtime maintenance

The development image, also used by the running-service gate, selects `php:8.5.14-cli-bookworm` for the
[December 17 PHP security release](https://www.php.net/archive/2026.php). Composer requires `>=8.5.14 <8.6`
and emulates 8.5.14 for dependency resolution; emulation does not patch the executable. The startup guard and
gate require a stable PHP 8.5 patch at or above 8.5.14.

After changing the baseline or security INI, use the owning runtime's rebuild procedure and start that exact
checkout again. Rebuilding an image alone leaves the old process running. Before `./bin/build`, check what
the recreated service actually runs:

```sh
./bin/exec php scripts/check-php-runtime.php
./bin/exec composer check-platform-reqs
```

The first command prints the real PHP version and checks the startup security setting. The second checks the
installed packages against the real PHP and extensions, not the simulated Composer platform.

### Session-upload follow-up

PHP's [October 21 advisory](https://www.php.net/archive/2026.php#2026-10-21-5) identifies 8.5.12 as the fix for
CVE-2026-109618 and CVE-2026-109619. The [October 23 follow-up](https://www.php.net/archive/2026.php#2026-10-23-1)
(CVE-2026-115560) additionally describes startup `php_binary`/`php_serialize` serialization switched to `php` at
runtime before `session_start()`, with session upload progress enabled. An upgrade alone is not a complete answer
to that follow-up.

The inspected starter uses the default `php` session serializer, does not start sessions or switch their serializer,
and has no session-upload-progress feature. We nevertheless disable `session.upload_progress.enabled` in startup INI
as a temporary precaution, enforced by the guard. This takes effect before request parsing, unlike an application
`ini_set()`. Keep it disabled until a separately verified upstream fix permits removal. Future session features or
runtime overrides require reassessment; this is neither evidence of compromise nor a production security audit.

See [local Docker, worktree and build operations](docs/engineering/LOCAL_TOOLING.md) for explicit main/worktree
selection, guarded teardown and gate output.
