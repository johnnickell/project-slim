# Local Docker, worktrees and build evidence

Use these commands when preparing, validating or retiring this repository. Python 3, Git, Docker with native
Compose v2 `!override` support, and the target's normal dependency access are prerequisites. Worktrunk is needed
only for guarded source removal and must support `remove --foreground --format=json --yes`.

## Select the checkout

`bin/up` and `bin/down` without a selector always operate on the canonical main checkout. From an isolated
registered worktree, explicitly select it for lifecycle commands. Tooling, Composer and focused wrappers inside
that worktree select its project automatically. Main is resolved through Git's common directory and registrations,
including when resolution starts in a linked checkout's subdirectory. Do not set ambient `COMPOSE_FILE` or `COMPOSE_PROJECT_NAME` to
choose a target; the wrapper selects files, project and environment explicitly.

```sh
./bin/up                                      # Main stack
./bin/down                                    # Main down, named data volumes retained
./bin/up --worktree /absolute/registered/path  # One isolated stack
./bin/down --worktree /absolute/registered/path
```

Git registrations resolve paths, branches and unambiguous short names. Ambiguity fails before effects. Each
worktree's project hashes the canonical repository and exact checkout path, so branches may change without
renaming its resources. Worktree ports bind dynamically on loopback; inspect the actual published port with
`./bin/runtime docker compose ps`. Compose health is not proof of an application/browser journey. No shared
ingress enrollment, custom DNS, certificate enrollment, database migrations or imported main data is implicit.
Already-enrolled local projects maintain their host binding and HTTPS preview during startup as described below.

## Worktree layout support

The `.config/fight-worktree-layout` declaration (`sibling-v1`) selects the default for new Slim worktrees:

```text
<main-parent>/.worktrees/<main-basename>/
  source/<slug>/                  Git worktree and installed dependencies
  runtime/<compose-project>/     locator, private Compose/preview config, output and Compose scratch
```

Use the installed Work or Build selection for new source; Sync uses the declared layout only when it must
recreate source. For an explicitly approved manual allocation, verify canonical main, the unoccupied exact
source slot and effective Worktrunk hooks before `wt -C "$main" switch --create "$branch" --base develop
--path "$checkout" --no-cd`. Do not mount the common parent or link it through main. The repository's `.git`
common directory is the separate read-only Git metadata mount. Main keeps its current paths and data.

Reuse the exact registration for an existing Work, Build, Sync, QA or Land run. Legacy `.runs/worktrees/`,
`var/worktrees/<project>/` and `.runs/compose/<project>/` remain in place until eligible retirement. Both readers
work regardless of whether the declaration is present. To roll back **new allocation only**, remove the marker;
do not roll back the dual-layout readers or move existing paths. A legacy state or Compose cache pins the old
location. An aliased path, conflicting runtime claims or a moved locator holds selection rather than migrating it.

`./bin/runtime inspect --worktree /exact/path` reports the registered branch, full revision, Compose identity,
state location and native resources without creating configuration. Preparation records that identity in the
locator. Keep the run binding, locks, handoffs and independent reports in canonical `.runs/`, outside disposable
source and runtime. A surviving locator resumes finish from the original absolute path after native Git removal.

From the selected isolated checkout prepare dependencies/runtime with:

```sh
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/up --worktree "$PWD"
./bin/exec npm --prefix client ci --no-audit --no-fund
./bin/build
./bin/build --force                           # Deliberate fresh application gate
./bin/exec php --version
./bin/runtime inspect
```

`bin/up --worktree PATH --build-only` builds images without starting the stack. This repository's tooling
service is `web`. Use its bundled npm to install the frontend lock on first setup or after lock changes. The
application gate builds the browser workspace into `public/build/` as seen in the container. In sibling worktrees,
that path and `var/` are separate binds from `runtime/<compose-project>/output/`, not from main or the source slot.
The host build pointer and coverage artifacts follow those output paths. Run the gate
before opening the loopback URL. Composer/quality commands retain the project's dependency and coverage policy.
Main and worktrees have separate images, networks, source mounts and generated output. Each runs its own ephemeral
`postgres_test`; PostgreSQL tests cannot use the application URL. The optional [`postgres` account service](LOCAL_ACCOUNT.md#local-https-and-private-capture)
uses its own checkout volume. Neither database publishes a host port. The native Git common
directory is mounted read-only so linked-worktree locators function without a metadata copy.

## Two caches with different lifetimes

Docker's ordinary shared builder retains downloaded layers and build cache across worktrees. Lifecycle down
never runs a machine-wide prune, clears a shared builder or force-removes an immutable image ID. Isolated down
removes only reserved task image tags, project containers, private networks and disposable named volumes.
Main down preserves named data volumes. Unknown resource labels and foreign consumers, including stopped
containers, hold the affected teardown instead of being treated as disposable. `Unqualified volume … on project
container …; retain container and storage` means Docker inspection could not match a mounted volume to the
checkout's qualified volumes. Down holds before stopping or removing the container, so Docker cannot discard
the mount record or auto-remove its storage. Anonymous volumes can trigger this hold.

A normal `bin/build` runs offline planning validation freshly. The selected runtime's `var/build.json` pointer
stays with its generated artifacts. New gate logs and receipts are retained in the canonical Git base at
`.runs/build/gates/<compose-project>/run-*/`; the build lock is in the same project's gate directory.
Each new pointer is relative to the canonical Git base and can only reuse evidence for the selected project and
checkout. Older checkout-relative pointers still read their original evidence in place if it qualifies. Reuse requires identical
source, installed dependencies/lockfile, governing instructions and generated artifacts, plus unchanged
original evidence. Database contents/schema/identity, containers, runtime tools and inherited environment
values are not fingerprinted or queried for cache reuse. Ordinary planning record Markdown is
excluded from application inputs; planning conventions, agent instructions, ADRs, templates and executable
planning inputs remain covered. Symlink targets and bytes/modes are covered. Missing, changed or unreadable
evidence cannot qualify a hit. Concurrent builds of the same checkout are refused. During cutover, the
wrapper also takes the old lock at `<selected output root>/var/build.lock`. It keeps an existing inode or
creates one empty compatibility lock on first use if none exists: skipping a missing path would let an
older wrapper create and lock it mid-build. Do not replace or delete either lock file. The old path receives
no new logs or receipts. A different checkout has separate locks and can still build.

A cache hit skips build preparation, including dependency installation/update and image builds.
On a miss, configured preparation runs first and its resulting dependency contents become the gate inputs.
A miss executes the entire existing gate and reports its reason and original exit. `--force` invalidates the
pointer before fresh execution; failures never publish a success. Changing Pi roles or recreating runtime
services does not invalidate an otherwise qualifying receipt. Old cache formats require one fresh build.
Report fresh planning separately from the named original application receipt; a cache hit does not provide
independent Review/QA acceptance or permit publication/merge by itself.

### Detached task build

Run from the selected checkout. Use the absolute, canonical TASK run directory from the current Work, Build or
Sync binding, not `/private/tmp` or a new run. Give each attempt its own log and exit file. For example, set
`run_dir` to that directory, and `attempt` to a unique name such as `work-01-build`:

```sh
screen -dmS "$attempt" /bin/zsh -lc '
  umask 077
  set -o noclobber
  ./bin/build > "$1/$2.log" 2>&1
  print -r -- $? > "$1/$2.exit"
' sh "$run_dir" "$attempt"
```

Use fresh filenames for a distinct attempt. Inspect the exact log, then require an exit file containing `0`.
Once preparation or the gate starts, only a successful gate result clears the recovery hold automatically.
A failed preparation, nonzero gate result or lost result leaves
`<base>/.runs/build/gates/<compose-project>/incomplete`, which names the original `run-*` directory. Compose
can return exit `1` after dispatch without reporting whether the work stopped. A nonzero exit file is not proof
of settlement, and a missing exit file is not permission to retry. The preparation and gate inherit both locks,
but free locks and an exited launcher do not prove that a descendant or Docker operation has stopped.
Do not restart, switch to an older wrapper or use `--force` while the original effects are uncertain. A new
wrapper refuses that checkout while the hold remains, even with `--force`.

Keep the exact checkout out of new builds while the stage owning the interrupted attempt reconciles it.
Within that stage's authority, inspect the receipt and log, original host process tree, and any in-flight
operations and work in the exact Compose project. For an interrupted older wrapper, these same checks are necessary before adopting the new
wrapper; the old wrapper does not record an `incomplete` file. If absence cannot be established, leave the
hold in place. Only after the owning stage records positive absence in the bound TASK run may the operator
remove just the transient `incomplete` file, if present, and launch a new attempt. Preserve both locks and the original
receipt and log. A gate receipt is not the detached launcher's exit file or independent acceptance.

### Runtime state and evidence retention

The locator and generated Compose config are in the selected runtime directory, not a second resource inventory
or a worker/PID admission ledger. Application boot never depends on `.runs/`.
Keep evidence while consumed; record final results in the existing work record/PR before retiring exact owned
scratch and generated output. Preserve unknown/unique data and unrelated sessions. No new TASK record is
required for this explicitly authorized rollout.

## Retire Docker before source

The single `bin/runtime finish` command below runs public `bin/down --worktree PATH` first. It checks native
Docker inventory again before removing source. Unavailable inventory, surviving project resources or changed
identity hold removal. Preserve the locator until source retirement. Do not delete source with raw Git/rm,
force Worktrunk or bypass its hooks.

After required independent acceptance, exact publication verification and durable outcome recording, run from
the canonical safe checkout:

```sh
./bin/runtime finish --worktree /absolute/registered/path   --outcome /absolute/surviving/outcome.md --published-oid FULL_OID   --pr https://github.com/OWNER/REPOSITORY/pull/NUMBER
```

Use the existing canonical path to the outcome file, not a symlink. Write it outside the selected source,
its pinned sibling or legacy runtime, and any separate legacy `.runs/compose/<project>/` cache. The canonical
`.runs/tasks/<TASK-ID>/runs/` directory is suitable. Finish invokes down first, then checks the outcome path and
the exact live PR, ref and published OID before source or configuration removal. The guarded remover also
requires clean tracked/untracked source, no active source consumers and no filesystem protections.
Ignored files inside the disposable directories include dependency installs and build output. Save any evidence
needed after retirement outside those directories. Finish inspects all container mounts, including stopped
containers. Exact, child and aliased bind dependencies hold; a covering parent requires positive process
visibility. A missing stopped bind can pass only if its path and visible ancestors, including symlink targets,
prove it is separate from both source and runtime. Denied traversal is not absence. A running container can still
use the old mounted object after its host path disappears; without proof of that live object's identity, finish
holds source without stopping the peer. Host readers, writers, working directories and filesystem protections
still hold removal. Finish checks host and Docker consumers again after the final live publication check, then
rechecks source and runtime identity. These observations do not lock out new readers. Finish rechecks effective
pre/post-remove hooks in both canonical and target contexts. Only absent hooks or the exact repository hook
in `.config/wt.toml` are admitted; unknown/user/changed hooks retain source without suppressing Docker down.
Native per-invocation consent never persists trust or skips a hook. A canonical checkout missing the supported
`bin/down` must adopt it through normal delivery before removal; do not patch an active main checkout to
circumvent that hold.

An open PR qualifies once it is ready for review and its exact head is published. Check status
does not affect cleanup. A verified merged PR also qualifies.
Finish uses Worktrunk's ordinary clean-source and non-force branch checks. If Worktrunk retains the exact
unmerged local ref, record that outcome; do not force it. The remote PR branch survives.
Verify source, registration, local ref, runtime and generated config absence separately.
After an interruption or a source hold, run the same `finish` command from the canonical checkout with the
original absolute path, outcome file, full published OID and PR URL. First confirm the interrupted operation
has stopped and check the exact Git registration/ref, runtime locator and scoped Docker inventory. A missing
checkout or an exit code does not prove retirement. Private configuration writes stage a new file beside the
runtime directory before renaming it into place. A retry does not reuse or delete an abandoned draft. If a writer
still holds the directory lock, leave it alone and wait for the owning operation to settle before retrying.
Older fixed `*.tmp` files inside the runtime directory can hold recovery. With a valid locator, Docker teardown
can still proceed, but finish retains source and generated configuration. Keep unknown files in place. Only after
you verify a particular file belongs to the interrupted operation and its writer is gone, record its path and
identity, move it to private evidence outside the disposable paths, and retry with the same checkout and outcome.
For an unqualified volume hold, keep the container, its mounts and the original locator. Record the exact
container ID, volume identity, creation provenance and all consumers (including stopped containers) in private
evidence. The storage owner must verify ownership and carry out a separately authorized disposition for that
exact storage before you retry. If proof or authority is missing, leave both the container and volume in place.
Do not relabel, force-remove or prune to bypass the hold.
If source is already gone, Docker cleanup still needs the original locator to identify surviving project resources.
Without that proof, leave them in place and record the hold. Keep the locator and outcome outside disposable source
until finish verifies absence. Repeating after successful retirement uses the original path, never a surviving ref.

## Preview a run evidence batch

Start with top-level names and explicit owner references, not recursive scratch contents. Keep canonical reports,
locks and necessary history. Classify known inactive entries as relocation or retirement candidates; leave entries
with unknown owners unresolved. Do not select source registrations, runtime locators, certificates or shared data
for this procedure.

For a separately selected inactive batch, save a dry-run manifest outside it. List each original and proposed path,
type, mode and SHA-256 digest of the file bytes, plus exclusions and ownership proof. Check for live readers and
writers, path aliases, symlinks and collisions. Changed bytes or modes, a new consumer, an ambiguous owner or an
occupied destination voids the plan. A dry run never grants permission to move or retire real evidence.

Keep old links readable through an explicit locator that maps each old path to its verified new path; do not edit
historical receipts or use links to redirect active writers. Reversal verifies the same identity and a vacant
original path before moving back. Confirm the applied batch has no new proposals on repeat. Use disposable
fixtures to exercise apply and reversal without touching actual history.

## Runtime-free qualification fixtures

An owning qualification caller can pass `runtime_free_fixture=True` to
`scripts/local_tooling/worktrunk.py`'s guarded `remove` with the fixture's canonical primary, exact linked
checkout and expected commit. This is for generated local Git fixtures. The caller must establish ownership.
The guard requires absent remotes, application declarations, runtime settings and project Docker resources,
successful native inventories and absent effective removal hooks. The existing source, ancestry, consumer
and protection checks still apply. Retry only with the original absolute path. Published delivery and
application or QA environments use the Docker-first path above.

## Local QA and shared HTTPS

For a TASK's required checks, the [QA agent runs the scenario and collects evidence](WORKFLOWS.md#qa-owns-verification-and-evidence).
Use the bound checkout and revision, the commands above, and disposable data. For an unenrolled browser smoke
check, use the loopback URL reported by `./bin/runtime docker compose ps`. If the scenario requires enrolled HTTPS,
verify the browser's origin and served checkout against the binding with normal DNS and verified TLS. A loopback
smoke check is not a substitute. If the required browser, supplier, binding or trust setup is unavailable, record
what could not be verified and who owns the prerequisite; continue checks that do not need it.

A person can preview voluntarily; do not require them to start or observe a QA session or return its evidence.
For an authorized explicit preview of the same running checkout through shared HTTPS, run from that checkout
with an absolute path to a Fight Agent OS supplier checkout that supports framework previews.

```sh
./bin/ingress certificate --certificate-action setup --supplier "$supplier"
./bin/ingress preview --supplier "$supplier"
```

Operate the shared supplier separately. In Herd mode, render the owned include after certificate setup
and before preview. For a single framework, use `./bin/ingress herd-config --supplier "$supplier"`.
For multiple frameworks, render all consumers together using the supplier's documented command.
Inspect, install, syntax-check and reload the owned Herd include explicitly. See
`docs/engineering/RESOURCE_LIFECYCLE.md` in Fight Agent OS for details.

The framework owns its HTTP service and readiness. Stop this checkout and its gateway together using
`./bin/down --worktree "$PWD"`. Remove its preview leaf explicitly with
`./bin/ingress certificate --certificate-action remove --supplier "$supplier"` after teardown.

## Maintainer ownership

`etc/local-tooling.json` binds local runtime setup, the gate and artifact paths. Update it whenever
those contracts change. `scripts/local_tooling` owns this checkout's adapters. Guarded native removal modules
(`resources.py`, `source.py`, `publication.py`, `worktrunk.py`) were adopted verbatim from Fight Agent OS
`scripts/resource_lifecycle` at `cbdf91562b2a5a8afb1c67cb83f24891f52015c5` (2026-11-02). Runtime selection and
build evidence are local adaptations, not copied provider application services. Changes require explicit
comparison and qualification; no private-path dependency, symlink or automatic synchronization is installed.
Validate these tools directly with native Compose/Worktrunk and normal gates, outside product test suites.

Local development builds set native `BUILDX_NO_DEFAULT_ATTESTATIONS=1` for the build command so cached executable layers retain a stable immutable image identity instead of a timestamped attestation index. Release/publication commands retain their own policy. This does not permit publishing local images.

Use `./bin/runtime docker ps` to list all selected-checkout containers and their published ports, including plain-run tool previews. `docker compose ps` lists Compose services only.

## Automatic local domain registration

The reviewed local Fight installation owns its canonical `var/local-ingress/hosts.json`.
Configure discovery once with that supplier's `bin/local-domain install`, or set
`FIGHT_INGRESS_SUPPLIER` to its absolute checkout path for one invocation. Discovery
uses `fight/local-ingress.json` beneath `XDG_CONFIG_HOME` (default `~/.config`), never
a private author path. DockerProxy is optional; the standard supplier supports its
own loopback front door and scoped DNS. Unenrolled projects retain ordinary startup.

Enroll this app's chosen `local.{domain}` explicitly using the supplier's
`bin/local-domain plan --project-root /absolute/canonical/app --namespace local.example.com
--primary`, then apply the printed plan. `local.example.com` is illustrative; this
starter does not choose a public domain for its users. DNS, trust and project leaf
preparation remain separate explicit operator operations.

Once enrolled, `bin/up --worktree /exact/path --task TASK-NNNNN` updates the shared
local registry, including build-only preparation. Existing bindings remain stable;
new worktrees may infer a TASK only from `feature/task-NNNNN-*` and its actual record.
Normal startup then connects the running app through its exact HTTPS preview.
Main uses its explicitly assigned base name. Missing configured supplier, certificate
or routing prerequisites fail clearly. No fallback origin, silent CA enrollment,
shared service restart or database import occurs.

`bin/ingress` can use the same discovery pointer when `--supplier` is omitted.
The supplier's local-domain preview/remove operation retires bindings explicitly
before source retirement; `bin/down` stops runtime but retains names for restart.
Project leaves cover the base and one-level wildcard; use explicit certificate
`renew`/`restore` and refresh affected gateways, preserving the shared CA.

This adapter rollout was authorized with Fight Agent OS TASK-00589 on 2026-11-10.
Only local tooling changes; no framework product capability or dependency upgrade.
Validate with native commands and this repository's full gate. Independent acceptance,
publication and live installation remain separate from implementation.
