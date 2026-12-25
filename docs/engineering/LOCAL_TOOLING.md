# Local Docker, worktrees and build evidence

Use shared Fight PHP tooling for offline planning, and the installed `fight-project` for new local runtimes.
Slim owns Compose services, the one-shot Composer install, the HTTP readiness check and application checks.
Agent OS owns checkout selection, orchestration, routes and retirement. Hosted application jobs use native
Compose on their disposable runner without registering a project or configuring ingress.

## Offline planning and verification selection

Install a compatible [managed Fight PHP tooling pair](https://github.com/johnnickell/fight-agent-os/blob/acccd921c871eff302fa0afadd72c5264aee2aa4/docs/engineering/LOCAL_TOOLING.md#install-and-select-an-exact-provider)
once per workstation. Slim uses API 1: `./bin/planning-check` needs `planning`, `./bin/archive-planning`
needs `planning,archive`, and `./bin/verify` needs `verification-selection` and the capabilities of the checks
it selects. None installs tools or uses system PHP, the app image or a sibling Agent OS checkout. If a capability
is missing, select a compatible verified pair for fresh work. For interrupted work restore the original provider and CLI.

- `./bin/planning-check` validates without writing. `./bin/planning-check --write` explicitly refreshes views.
- `./bin/archive-planning` previews an exact selection. Apply only with separate authorization and the digest from that preview.
- `./bin/verify BASE` checks comparison and pending whitespace. Planning-only changes get offline validation;
  mixed and other changes run `./bin/build`. Use the actual base and complete Git history.

## Select the checkout

For new local work, use the qualified installed project command and its matching `PROJECT_ENVIRONMENTS.md`.
Register the canonical Git root as `project-slim`. Registration does not prepare or start an environment.
Finish pre-cutover work on its original revision and installation before starting work on the new model. A saved Pi
session does not select a harness. Do not migrate legacy overrides, locators, database volumes or preview state.
If an older standalone runtime is still running or partially retired, use its original owner; do not point the new
commands at it. For rollback, select a verified matching repository revision and installation for fresh work only.

From the registered primary checkout (`--main`):

```sh
./bin/up
./bin/runtime status
./bin/exec npm --prefix client ci --no-audit --no-fund  # First setup or changed lock only
./bin/build
./bin/runtime stop                                   # Pause, retaining data
./bin/down                                           # Remove the main stack, keeping named data
```

From a feature checkout, a missing TASK selector cannot target main: the provider checks the wrapper's exact
physical checkout. For a new isolated assignment outside Pi, use `fight-project project-slim worktree TASK-NNNNN`
and follow the matching runbook. For a bound assignment use the tool, not a second lifecycle launcher.

### Adopted TASK model

Use the original `fight-project project-slim up|status|logs|stop|down TASK-NNNNN` selection (in Pi use the
bound `fight_project` tool). Stop pauses and preserves named data; test database tmpfs need not survive.
Authorized `down` permanently retires new isolated TASK data, including `account_database`, in development,
delivery and QA. Main keeps its named data. Historical standalone runtimes retain their original storage rules.

Compose names the `web` image and reuses it for `php_dependencies`. The one-shot service installs the
Composer lock as the checkout owner and checks `vendor/autoload.php` before `web` can start. Inspect the same
selection's logs if it fails, fix the reported problem, and retry only after the first attempt has settled.
Slim checks the backend before the project command attaches shared HTTPS. `postgres_test` has no published port;
account setup uses a separate profile and volume. See [local accounts](LOCAL_ACCOUNT.md#local-https-and-private-capture).

From the assigned checkout, pass its exact TASK ID to the app wrappers, for example
`PROJECT_SLIM_TASK=TASK-NNNNN ./bin/build`. Use the same selector for `./bin/exec`, `./bin/composer`
and `./bin/phpunit`. `bin/runtime` sends `exec` through the installed project command with the exact checkout.
`bin/composer` requires the running `web` service, even for maintenance. If the original command lacks `exec`, set
`PROJECT_SLIM_APP_COMMAND` to the separately qualified app executable and keep the original registration
and ingress supplier. A refusal never falls back. The override does not change the lifecycle executable.

After independent acceptance, Land verifies the exact checkout, revision and publication and records the outcome
outside the checkout before calling the original bound `down` from outside source. The supplier checks the selected
checkout, Compose project and route binding before tearing down only that Compose project. If teardown fails or
selected resources remain, source removal does not start. After teardown, the supplier checks retirement evidence,
including the published revision, before retiring any bound route and removing source through Worktrunk. A refusal
at that later check can leave the checkout intact even though its isolated databases are already gone.

Do not substitute a whole-engine inventory or peer/reader scan. Main, external storage, peers and unpublished
source remain protected. If interrupted, recover the original binding, provider, supplier and engine, then repeat
only the outstanding action. Verify the Docker, disk and Git outcomes separately. Never replay through historical
`bin/runtime finish`.

The Worktrunk pre-remove hook remains a guard: a direct call to `bin/down --worktree` refuses rather than
retiring or ignoring an unbound checkout. The shared published retirement verifies and skips that exact hook
after doing its work. Do not bypass the hook to remove active or unpublished work. Historical standalone and
cancellation recovery use their existing owners and original tools, not this revision's wrappers.

## Worktree layout support

The repository declares `sibling-v1` in `.config/fight-worktree-layout`: new assignment source is in
`<main-parent>/.worktrees/<main-basename>/source/`, and the supplier keeps isolated runtime config and output
in the sibling `runtime/<compose-project>/` slot. The app files and reports are in the selected checkout mount.
Reuse the exact registered path for a resumed Build or Sync. Do not move older `.runs/worktrees/`,
`var/worktrees/` or `.runs/compose/` paths. Keep evidence, independent reports, and any retirement proof under
canonical `.runs/`, outside disposable paths. Never stage it.

## Application build

`./bin/build` runs offline planning before any application lookup or Docker check, then runs the full
application phase fresh in the selected checkout's running `web` service. It does not install dependencies
or require Python. The hosted runner uses the same application phase after its selector passes planning.

The gate streams logs and leaves coverage and frontend files in the selected checkout. Run at most one gate
at a time per checkout because these outputs are shared. Retain historical evidence with its original owner.
A gate result provides neither independent acceptance nor delivery authority.

### Detached task build

Run from the selected checkout with its verified app command and registration already set. Choose unique
filenames in the exact canonical TASK run directory:

```sh
screen -dmS "$attempt" /bin/zsh -lc '
  umask 077
  set -o noclobber
  ./bin/build > "$1/$2.log" 2>&1
  print -r -- $? > "$1/$2.exit"
' sh "$run_dir" "$attempt"
```

Inspect the log and require an exit file containing `0`. If the result is lost, check the original host
process and selected `web` service before starting a new gate. A lost Compose exit does not prove that a
dispatched check stopped.

## Local QA and shared HTTPS

[QA owns verification and evidence](WORKFLOWS.md#qa-owns-verification-and-evidence). Check the exact bound
checkout and candidate with disposable data. For an unenrolled loopback preview, use the `compose_project`
reported by the owning `status` and inspect its actual port with native Docker:

```sh
docker ps --filter "label=com.docker.compose.project=$project" \
  --filter label=com.docker.compose.service=web --format '{{.Ports}}'
```

For an enrolled scenario use only the URLs returned by the owning `up`. Verify with normal DNS and verified
TLS that the selected checkout serves the URL; loopback is not enrolled proof. Missing setup holds only that
scenario. A person's preview is optional and never an evidence prerequisite.

## Automatic local domain registration

Use the existing trusted ingress supplier, not a guessed hostname or a new registry. Follow the installed
project runbook. A project and its checkout must already have the appropriate binding for `up` to advertise
HTTPS; the command never enrolls, changes DNS or trust, or restarts a shared service. The supplier owns route,
binding and certificate retirement. `stop` is not retirement. The retired
[TASK-00068](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00068-TASK.md)
records the v3 follow-up for reference; this adoption does not implement it.

For authorized certificate maintenance from the exact checkout, set `FIGHT_INGRESS_SUPPLIER` to the existing
trusted supplier and use `./bin/ingress certificate --certificate-action ACTION`. `./bin/ingress herd-config`
renders that supplier's include for the canonical framework. Follow the supplier's certificate and Herd runbook;
do not edit another checkout's include or remove a shared root certificate. Neither command starts a preview.
The preview starts through the owning `up`, and eligible isolated retirement through the owning `down`.
