# Shared Pi workflows in Slim

## Provider and target

Use the installed Fight Agent OS skill suite and Pi harness as shared provider resources. Resolve the owning skill
from Pi's supplied resource path; resolve its Markdown/script references relative to that skill, never this checkout.
The invocation checkout is the target. Matching TASK IDs in different repositories do not establish identity.
Do not copy skills, invent installation paths, create symlinks, change global settings or enroll a project to run work.
Missing shared resources hold only the affected workflow with an explicit prerequisite.

The provider's `docs/engineering/PROJECT_CONTEXT.md`, `EXECUTION.md`, `REVIEW.md`, `QA.md`,
`QA_REPORT_TEMPLATE.md`, `LANDING.md`, `HANDOFFS.md` and applicable `QUALITY.md` sections supply shared process and
report definitions. Apply the substitutions below throughout their nested references and delegated role requests.
Local accepted requirements and gates prevail over provider application examples.

## Slim substitutions

| Shared reference | Slim authority |
| --- | --- |
| Target instructions/profile/context | `AGENTS.md`, this binding, `planning/CONVENTIONS.md`, `planning/agents/` |
| Board | `planning/tickets/BOARD.md`, not `planning/tasks/BOARD.md` |
| Foundation | `ARCHITECTURE.md` and `planning/epics/00001-EPIC.md`; no required `planning/FOUNDATION.md` |
| Technical standards/ownership | `docs/engineering/STANDARDS.md` and `planning/adr/0001-application-ownership-and-orchestration.md` |
| Record templates and ID allocation | Target `planning/{epics,tickets,tasks}/` templates, live/archive inventory and `planning/MIGRATION.md` |
| Planning refresh and delivery | Offline `./bin/planning-check --write` completes eligible parents and refreshes views; default check rejects drift. Land owns [publication closeout](../../planning/CONVENTIONS.md#publication-closeout), exact live subject validation and eligible resource retirement without a persistent delivery queue. The Board remains `planning/tickets/BOARD.md` |
| Parent completion | Apply local bottom-up automatic parent completion in the same change; preserve terminal/archived parents and historical dependency edges |
| Branch and checkout | Selected checkout, `feature/<description>` from `develop`; preserve an authorized existing branch and path. Work, Build and Sync use [Slim's declared layout](LOCAL_TOOLING.md#worktree-layout-support) only for new allocations. Land retires from the canonical base using the exact bound path. |
| Runtime/gates | Use bound `fight_project` for TASK lifecycle. Use Slim's `./bin/*` wrappers and `./bin/build` for app checks, not the provider's app, database or frontend checks. |
| Hosted verification | Preserve each explicit target criterion, including TASK-00009/TICKET-00011/EPIC-00001; missing required proof is Unverified |
| PR body | No repository PR template currently exists; include TASK, scope, checks, review/QA provenance, risks and applicable evidence |
| Product/runtime examples | No Agent OS domain, PostgreSQL, managed agents or frontend/authentication claims; follow local product tickets |

TASK-00002 delivers new-only marked projections and archive tooling. Shared `grill`, `to-tickets`, `to-tasks`,
`wayfinder`, `work` and `land` instructions to refresh views use the explicit command above; builds only validate.
Archive apply/link repair remains dynamically unexercised by TASK-00002, which performs no actual archives.
Authoring accepted requirements/tasks does not grant implementation or archive authority.

## Scratch and canonical evidence

Use the canonical Git base for new execution evidence, even from a linked checkout:

- Build and Sync ledgers, locks and stage attempts: `<base>/.runs/build/<TASK-ID>/`.
- Work, Sync integration and Land handoffs: `<base>/.runs/tasks/<TASK-ID>/runs/<run>/`. For Build or Sync,
  use the bound ledger run ID and give retries separate files in that run. Keep exact links in the ledger.
- Independent review: `<base>/.runs/reviews/<TASK-ID>/review.md`.
- Independent QA: `<base>/.runs/qa/<TASK-ID>/qa.md`, with captures and run history beside it.
- Cross-task handoffs: `<base>/.runs/handoffs/<scope>/`. Exploratory notes and prototypes belong under
  `.runs/notes/<scope>/` or `.runs/prototypes/<subject>/`.

Resolve the base via Git common-directory and registered-worktree metadata. Record the project, TASK, run,
revision, exact source checkout, Compose project and pinned runtime locator in local evidence. Use the ledger's
links to resume after source retirement; read old exact-revision handoffs in place. Never create new loose logs,
dated roots, direct TASK folders or a separate Land tree. Keep historical paths, active readers and locks,
independent reports and shared or unknown data intact. Never stage or upload `.runs/`.

### Update the shared provider

Use a reviewed Agent OS revision with the TASK-00724 behavior: a bound canonical TASK run, run-specific Sync
handoffs, exact-revision legacy reads, and Build recovery after source retirement. `pi list` shows the installed
package; from its reviewed Agent OS checkout, `./bin/install-harness --check` verifies the installed copy. A
matching package alone is not workflow qualification. Check `fight_workflow_status` on a real bound stage and
use the provider's private SDK probes for cancellation, resume, two-repository isolation and old-reader
compatibility. Controlled probes are not a live interrupted publication.

If an update is needed, let the operator run `./bin/install-harness` and `./bin/install-harness --check` from
that reviewed checkout and start a fresh Pi process at a safe boundary. Do not rely on `/reload` for imported
modules, load two copies, update a running session, or move any existing worktree or run. An old or unverified
provider holds new workflow attempts needing these capabilities; recover existing evidence by its original links.

## Review, QA and delivery

Use `work → independent review → applicable QA → authorized land → human merge`.
A material contributor cannot independently accept their implementation or QA it. Work records outcome evidence
and stops before publication. Review and QA may write their own reports, not source/planning fixes or each other's
verdicts. Build coordinates fresh role sessions; it does not issue their independent conclusions.

Review adopts the provider's version-3 report and stable Spec SP-01–SP-05 / Standards ST-01–ST-05 criteria. Map every
TASK criterion to exact evidence, with Pass/Fail/Unverified/justified N/A. Include TASK/repository, branch, full
base/head OIDs, dirty-file identity/digests when applicable, reviewer involvement, findings/severity, commands,
fresh/inherited results, warnings, limitations and accept/revise. All applicable criteria must pass for acceptance.
Use version-2 reports only when their subject and evidence match; never select an older pass over current findings.

Publish complete canonical reports atomically and read them back. Missing/unreadable/stale/non-independent reports
hold publication; green tests or chat assertions are not substitutes. Changed OIDs alone do not invalidate review:
land may prove a mechanical reconciliation with old/new identity, effective diff/range-diff and fresh verification.
Changed behavior or uncertain interaction needs renewed independent review. Never rewrite old acceptance evidence.

QA uses the shared report template and PASS/FAIL/INCOMPLETE/N/A dispositions. Assess changed non-UI behavior and
executable instructions as well as UI. Use real API/library/CLI behavior where present; label instruction walkthroughs
as walkthroughs. Missing runtime/capture prerequisites remain INCOMPLETE. Only actual visual changes require visual
proof; do not invent screenshots for prose. QA reports defects without repairing them or publishing captures.

### QA owns verification and evidence

After independent Review accepts the candidate, the QA agent runs the applicable checks and collects evidence for
that exact revision. Read the TASK's acceptance criteria, verification steps and linked procedures together. Use
Slim's [isolated runtime and preview instructions](LOCAL_TOOLING.md#local-qa-and-shared-https), controlled fixtures,
browser or terminal automation, direct inspection and applicable prior evidence. Record the scenario, expected
and observed outcomes (including refusals), environment identity and sanitized evidence in the canonical QA report.
Work still runs implementation checks; neither Work's gate nor a voluntary human preview replaces independent QA.
Agent OS's human preview workflow is not a Slim QA prerequisite.

If a required check cannot run within existing authority, QA records the unverified behavior, impact, missing
prerequisite, its owner and the next action needed to make it available. Continue independent checks that can run.
Do not count the missing check as passed or N/A; report INCOMPLETE unless a confirmed defect requires FAIL.
Hold delivery where required proof is missing. Once the prerequisite is available, QA resumes the check and collects
the evidence. Do not ask a person to run a test, reproduce a problem, watch a session, return logs or screenshots,
confirm the result or waive the check. Access, enrollment, product and rollout decisions, and human merge remain
separately owned. This rule grants no new access or permission to change shared services.

### Completion and delivery

Local TASK `done` means implemented with all required acceptance verification; it does not imply independent review,
QA, publication, merge, archive, release or deployment. Preserve these facts separately. Land marks the TASK `done`, refreshes planning, and publishes the subject PR ready for human review. Convert an existing draft to ready. Verify the published head and ready state, report hosted CI as observed, and remove eligible task resources and the worktree in the same session. Required hosted checks gate merge.

An explicit `/skill:build TASK-NNNNN` delegates its documented work/review/QA/land and non-force push/open-PR effects;
`next`, a planning interview or an implementation-only request does not. Neither Build nor land grants merge,
force-push, releases, infrastructure enrollment, unrelated cleanup or another TASK. Preserve model pins, original
repair allowance and outstanding effects on resume. Cleanup touches only ownership-proven disposable resources.

## Delivery pre-submit and final handoff

These Slim substitutions apply to shared Work/planning/Land, including accepted-candidate closeout resumed after
acceptance. They preserve independent review/QA, the A→B contract, accurate hosted status and publication authority.

1. Land closes the independently accepted TASK, eligible parents and applicable authored current Board/Roadmap/
   README handoffs during delivery. Preserve historical acceptance/publication checkpoints and independent reports.
   Refresh views offline and inspect the administrative diff; no persistent delivery marker/table or pending-merge queue.
2. At intake, before publication and final handoff, verify the exact live own PR repository/subject/title, bound
   default/base, feature branch, full head and remote candidate. Missing/conflicting proof holds the affected
   effect. Closed-unmerged is not delivered; merge requires exact hosting and integration evidence, never inference.
3. Keep actual PR URL as publication history, and current delivery/cleanup result/time/identity in the durable
   ignored receipt and actual PR. Report hosted checks on the verified ready PR and preserve its remote head.
4. Complete eligible owned local Git/Docker/storage retirement under the contract below. Resume only missing
   effects after interruption. Human merge remains separate; no routine post-merge planning maintenance or
   another tracked commit merely to certify final delivery/cleanup success.

Planning checks/build remain offline and read-only. Routing never scans historical PRs or infers acceptance.

## Bound target and required retirement

Before reconciliation, pre-publication and final handoff bind the live GitHub default against Slim's `develop`
policy and existing subject PR using the resolved provider's `.pi/skills/land/scripts/bind-target.py` with target
`--root`, `--policy develop`, and existing `--pr`/`--head`. Retain the observation and use the bound base throughout;
stale `origin/HEAD` is not authority. Default/policy/PR conflicts need explicit disposition, not silent retargeting.

For a bound `fight-project` TASK, use the selected installation's `PROJECT_ENVIRONMENTS.md` and the
[adopted TASK model](LOCAL_TOOLING.md#adopted-task-model). Record the verified outcome outside disposable paths
and call the bound `down`. The supplier tears down the selected Compose project before removing published
source. Do not apply the historical engine inventory, peer mount or active reader guards to this path.

For existing standalone and historical cleanup, consume the provider's `docs/engineering/LANDING.md` cleanup-only
intake, inventory/preservation, live-consumer, Git/Docker retirement and postcondition/resume contract
(TASK-00534 plus qualified TASK-00537), alongside Slim's gates. Publication, document synchronization and eligible local retirement are separate required obligations;
held resources mean incomplete cleanup. Verified merged cleanup-only needs no metadata correction PR or repeated
acceptance gate. Discover orphan stacks independently of worktrees with source/path/topology/data corroboration.
After worker exit continue from the safe checkout with original model/ledger/authority; preserve active sessions.
Positively qualify Docker VM read-only sharing against all containers (including stopped), parent mounts, host
cwd/writers and stable preservation manifests. Unknown readers hold; never stop the shared VM. Preserve active,
dirty/shared resources, independent reports, credentials and durable data. Capture creating-container mounts
and named/image-anonymous volume creation provenance before removal. Inventory task-created versus merely used/
shared containers, networks, volumes, images and caches with size, discard authority, dependencies and disposition.
Reobserve exact identity and all consumers, including stopped containers, before each normal exact effect;
unknown/shared/durable/excluded or denied inspection holds without force/prune, shared shutdown or suppressed
cleanup errors. Resume only missing authorized effects and verify absence/preservation with finite recovery actions.

## Routing and Pi compatibility

For `next`, use only the root routing entry and the local lightweight convention; do not preload this execution
binding. `next` and `build` are explicit-only skills (`disable-model-invocation: true`); absence from automatic skill
metadata is expected. Verify availability from the installed resource/binding before recommending a command.
Return all active TASKs, otherwise the first ready TASK, plus independent available map frontiers and human inputs.
Unknown/stale evidence requires its owner's reconciliation, not a guessed acceptance or execution stage.

Check `fight_workflow_status` or `/fight-workflow` for the selected skill, effect, TASK, mode and bound checkout.
Build requires the same TASK in default mode. When the checkout is unbound, pass the chosen registered checkout.
For a selected Build TASK, use the installed provider’s `fight_build_stage` for each fresh role, including
repairs and cleanup-only Land. If it is unavailable, report the missing capability and hold that stage.
Preserve the selected tool policy. The separate deterministic exact-script policy cannot launch ordinary Build
stages. Follow the provider’s compatibility checks and process restart instructions after a runtime upgrade.

Before delegating, record the resolved target/provider paths, local substitutions, checkout, gates and completion
policy in the ignored project-context ledger and pass it to every fresh role. Child models and launch support need
actual qualification; an installed package/version or this document alone does not prove end-to-end delivery.
