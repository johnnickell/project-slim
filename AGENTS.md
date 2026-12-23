# AGENTS.md

## Work routing

For “What's next?”, `next`, or an unqualified `/ask-matt`, go straight to the [Board](planning/tickets/BOARD.md)
before general project orientation. Read its current human decision and active work; otherwise select the first
executable ready TASK in Board order. Use the [Wayfinder index](planning/wayfinder/README.md) for map status and current frontier pointers.
Follow [lightweight work routing](planning/CONVENTIONS.md#lightweight-work-routing) for validation,
bounded evidence reads and planning handoffs. Historical publication checkpoints do not create current merge
instructions or recurring post-merge planning work. Recommend and stop; load execution guidance when work is invoked.
This routing path does not require reading README, architecture, full project context, task history or receiving skills.

## Project guidance

Keep verification proportional to the changed behavior. Each added check must cover a concrete risk that
existing checks do not already cover. Do not duplicate dependency installation, validation, test suites or
release lanes for unchanged inputs. Keep qualifying gate results as evidence; each application gate invocation
runs fresh. Prepare dependencies only on first setup or when inputs change. Validate tooling with its owning
commands, without adding tests of wrappers, checks or release
machinery. Investigate flaky failures; do not hide them with retries or accept a warm rerun as proof that a
clean build works. Expand release certification only for an explicitly approved compatibility requirement.

For execution or substantive planning changes, load the applicable guidance below. The read-only routing
path above takes precedence over broad orientation reads; it does not waive engineering or delivery rules.

For Docker preparation/teardown, isolated worktrees, guarded source removal and gate output, follow
[local tooling](docs/engineering/LOCAL_TOOLING.md). `./bin/build` runs fresh planning and application checks.
For launcher or preview work,
follow [local ingress ownership and failure rules](docs/engineering/LOCAL_TOOLING.md#automatic-local-domain-registration).

Read `ARCHITECTURE.md`, `planning/README.md`, `planning/CONVENTIONS.md`, `planning/agents/`, [engineering standards](docs/engineering/STANDARDS.md), and the [shared workflow binding](docs/engineering/WORKFLOWS.md) before changing behavior. For PHP implementation or independent review, use the [PHP standard checks](docs/engineering/PHP-STANDARD.md) to distinguish gate results from rules that require source review. Work in independently verifiable vertical slices. Use the repository-owned `./bin/build`, `./bin/phpunit`, `./bin/up`, `./bin/down`, `./bin/composer`, and `./bin/exec` commands; `./bin/build` is the required application gate. Use `./bin/verify BASE` for a scoped comparison; only recognized planning-only changes can complete without the application gate.

Slim owns `src/`, its explicit Fight Common container definitions, routes, middleware, handlers, HTTP, presentation, and future adapters. Fight Common and Fight AccessControl are public Composer dependencies only. Do not implement login, persistence, browser journeys, releases, tags, Packagist publication, template enablement, or create-project distribution without a local ticket.

Land owns [publication closeout](planning/CONVENTIONS.md#publication-closeout): independently accepted TASK/
current-doc closure, exact live own-PR/default/head/remote validation and eligible owned local Git/Docker/storage
retirement. Human merge remains separate; preserve open-PR remote heads and historical acceptance/publication.
No tracked delivery queue or recurring post-merge bookkeeping. Planning checks stay offline; uncertainty holds
the affected action. Routing, Review and QA remain read-only.

The [QA agent owns independent verification and evidence](docs/engineering/WORKFLOWS.md#qa-owns-verification-and-evidence).
A person's preview is optional, never a test or delivery prerequisite. Keep genuine access, product, rollout and
merge decisions separate from testing.

## Run and Worktree Isolation

Use the shared [scratch and canonical evidence paths](docs/engineering/WORKFLOWS.md#scratch-and-canonical-evidence): Build coordination under `.runs/build/<TASK-ID>/`, work under `.runs/tasks/<TASK-ID>/runs/`, and independent reports under canonical base `.runs/reviews/` and `.runs/qa/`. Allocate new isolated checkouts using the [declared worktree layout](docs/engineering/LOCAL_TOOLING.md#worktree-layout-support). Reuse exact selected or bound checkouts in either layout; never move a registration on resume. Existing date-slug evidence stays in place. All `.runs/` content is gitignored and must never be staged.

## Branch Conventions

Create feature branches from `develop` as `feature/<description>`. Never commit directly to `develop` or `main`.

## Pre-Submit Gate

Before committing or creating a PR, run `./bin/verify BASE` with the actual comparison base.
It checks whitespace and runs offline planning validation for recognized planning-only changes. Mixed and other changes
must pass the full `./bin/build` gate. Do not proceed if the comparison or a selected check fails.

For a long non-interactive application build, use the
[detached build command](docs/engineering/LOCAL_TOOLING.md#detached-task-build). Inspect the log and require an exit file
containing `0`; a foreground timeout is not a build result.

## Planning

See `planning/CONVENTIONS.md` for the canonical planning structure: ticket lifecycle, BOARD.md execution frontier,
Wayfinder maps, EPIC/TICKET/TASK conventions, file naming, templates, and explicit-only archive operations. Old IDs
are provenance only; see `planning/MIGRATION.md`. Never archive as a completion side effect. `./bin/archive-planning`
supports only new-schema records and separately governed Wayfinder maps. Require an explicit archive request and
review the dry run before `--apply --confirm DIGEST`; implementation/completion never authorizes an archive.

### Pre-PR Sync Checklist

Before final commit and PR for any feature or bug fix:

1. Mark the implementation TASK `done` only with verified acceptance criteria; only EPIC → TICKET → TASK is supported, and old IDs are provenance, not executable aliases
2. Reflect that implementation outcome in `planning/tickets/BOARD.md` during the documented planning transition
3. Recalculate the "What's Next?" contract if dependencies shifted
4. Update parent TICKET and EPIC progress sections
5. Update `ROADMAP.md` if strategic progress changed
6. Verify completed dependency edges are no longer treated as unresolved blockers; retain those edges as history
7. Explicitly refresh marked views with `./bin/planning-check --write`, then run read-only `./bin/planning-check` to reject drift. Builds must not refresh planning. Do not commit or publish with a failing required gate

When completing a TASK, apply [Automatic parent completion](planning/CONVENTIONS.md#automatic-parent-completion)
in the same operation; do not leave a separate parent assessment or closeout action for the user.

## Certification retirement

Test owned application behavior and meaningful package integrations. Do not create or restore framework-support
certification files, receipt readers/generators, dependency certification matrices, or tests of those mechanisms.
Validate build, configuration and planning tools directly with their owning commands, outside product suites.
Historical certification notes remain history, not current gates.

## Clear communication

Lead human-facing replies, plans, reports, handoffs, PR descriptions and documentation with the result or
needed action. Use familiar words, short sentences and enough context to explain why. Explain necessary
technical terms; remove repetition and detail that does not help the reader. Preserve facts, uncertainty,
decisions, requirement strength, domain names, code and quoted evidence. Make factual corrections explicit.
Check clarity before sending; no separate rewriting pipeline or rigid word limit is required. Agent-facing
instructions still need precise conditions and boundaries.

Follow the local [testing guidance](docs/engineering/STANDARDS.md#test-quality-and-suite-balance) for coverage, useful tests and suite balance.
