# Roadmap

## In progress

Use the [current Board merge observation](tickets/BOARD.md#now): PR #19/#21 are verified merged/integrated;
publication-pending text below remains historical and creates no recurring merge/reconciliation request.

The [Board](tickets/BOARD.md) owns execution routing; this generated summary shares its record-owned selection.
[Land closeout](CONVENTIONS.md#publication-closeout) validates its exact live subject without a tracked delivery queue.
The [current planning handoff](tickets/BOARD.md#current-planning-handoff) owns decomposition, not this execution view.

<!-- planning:execution:start -->
| Route | TASK | Status | Unfinished blockers |
| --- | --- | --- | --- |
| Needs Info / Human Action | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](tasks/00066-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00068 — Pin Slim v3 preview without enrolling standalone reads](tasks/00068-TASK.md) | needs-info | [TASK-00066](tasks/00066-TASK.md) |
| Needs Info / Human Action | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](tasks/00038-TASK.md) | needs-info | [TASK-00037](tasks/00037-TASK.md), [TASK-00039](tasks/00039-TASK.md) |
| Needs Info / Human Action | [TASK-00025 — Invite users and recover pending invitations](tasks/00025-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00026 — Enable, disable, and restore users](tasks/00026-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00027 — Assign and remove user roles](tasks/00027-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00028 — Revoke another user's session with audit](tasks/00028-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00030 — Make Slim account storage and delivery configurable across environments](tasks/00030-TASK.md) | needs-triage | — |
| Needs Info / Human Action | [TASK-00033 — Keep Slim startup and account setup on the enrolled checkout origin](tasks/00033-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00040 — Limit password-reset requests without revealing accounts](tasks/00040-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00043 — Recover credential delivery on demand](tasks/00043-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00046 — Refresh Roles and Role–Permission views after committed changes](tasks/00046-TASK.md) | needs-info | [TASK-00045](tasks/00045-TASK.md) |
| Needs Info / Human Action | [TASK-00047 — Refresh Users and User–Role views after committed changes](tasks/00047-TASK.md) | needs-info | [TASK-00045](tasks/00045-TASK.md), [TASK-00025](tasks/00025-TASK.md), [TASK-00026](tasks/00026-TASK.md), [TASK-00027](tasks/00027-TASK.md) |
| Needs Info / Human Action | [TASK-00055 — Reuse AccessControl principal resolution where Slim has parity](tasks/00055-TASK.md) | needs-info | [TASK-00053](tasks/00053-TASK.md) |
| Needs Info / Human Action | [TASK-00056 — Reuse AccessControl Role and Permission catalog reads](tasks/00056-TASK.md) | needs-info | [TASK-00053](tasks/00053-TASK.md) |
| Needs Info / Human Action | [TASK-00059 — Move Role write transactions behind the command handlers](tasks/00059-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00061 — Retire the Slim file backlog at hosted activation](tasks/00061-TASK.md) | needs-info | — |
| Ready Frontier | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](tasks/00037-TASK.md) | ready-for-agent | — |
<!-- planning:execution:end -->

[TASK-00009's canonical gate](tasks/00009-TASK.md#post-merge-reconciliation--pr-20) is integrated through PR #20.
Accepted A retains its independent Review/QA and hosted proof; metadata-only B passed final delivery CI before
human merge. The gate's read-only host planning, running-service PHP phases and single attributed PHPUnit run
are delivered. Future product scope remains separate; the broader local runtime contract stays with
[WF-002](wayfinder/tickets/WF-002-local-development-runtime-contract.md).

### Historical TASK-00008 host-boundary closeout

[TASK-00008's OWNER-01 host-boundary revision](tasks/00008-TASK.md#current-owner-01-host-boundary-revision--2026-10-25)
is independently accepted and behaviorally QA-passed for C `54e8a995df8c3a4494d70b658c8848d464c87e57`, without
replacing the gate or duplicating tests. This D administrative closeout synchronizes current handoffs; Land records
PR #19 publication and final live verification in its ignored receipt and PR body. TASK-00009 remains separately
invoked and first ready; no successor work starts here. TICKET-00011/EPIC-00001 stay open for unfinished gate/HTTP
work and required hosted integration. WF-002 remains paused; the [TASK Board](tickets/BOARD.md) owns routing.

### Historical original TASK-00008 acceptance and publication

[TASK-00008's behavior-suite and coverage implementation](tasks/00008-TASK.md#completion-notes) is independently
accepted and behavioral-QA passed for candidate `556adc5`; [PR #19](https://github.com/johnnickell/project-slim/pull/19)
is ready for human review and merge. It records 30 tests / 98 assertions in one execution, separate
Unit/Integration/Functional attribution, Domain/Application N/A, and visible Adapter Unit gaps. TASK-00009 is first
ready for the expanded gate and required hosted integration, followed by TASK-00010. TICKET-00011/EPIC-00001 remain
open for unfinished children; no eligible parent closeout is deferred. WF-002 remains paused. The
[TASK Board](tickets/BOARD.md) owns execution routing; no new scope or TASK-00009 execution is authorized by this
completion.

### Historical TASK-00007 merge reconciliation

[TASK-00007's merge reconciliation](tasks/00007-TASK.md#current-merge-reconciliation--2026-10-25) confirms
[PR #18](https://github.com/johnnickell/project-slim/pull/18) merged into `develop` at
`690225d5a6bdb27bb6533fe8c328a3f05f98e031` on 2026-10-25. Its tree matches verified administrative closeout
`f8f82c5`, preserving independent Review/QA acceptance of candidate `8b7a409` without implementation changes.
No runtime delivery/merge action remains; TASK-00008 is first ready, followed by TASK-00009/00010. Coverage,
the expanded gate and required final hosted integration remain outstanding, so TICKET-00011/EPIC-00001 stay open.
WF-002 remains paused. The [TASK Board](tickets/BOARD.md) owns execution routing; the checkpoints below are historical.

### Historical TASK-00007 delivery checkpoint

[TASK-00007](tasks/00007-TASK.md#independent-acceptance-and-delivery-checkpoint) has independent Review
acceptance and QA PASS for candidate `8b7a4092de397d461fa07f910d1ff9d4aab0f3ee`; Review R-01's ambient orphan
deletion is resolved and its historical revise report is preserved. [PR #18](https://github.com/johnnickell/project-slim/pull/18)
is the draft delivery PR; administrative closeout/final-head verification is pending at this checkpoint, not a merge
claim. TASK-00008 remains first ready, followed by TASK-00009/00010; the full gate/coverage and required hosted
integration are not claimed complete. TICKET-00011/EPIC-00001 remain open. PR #17 is integrated at base
`b904efd084ed0c7222927f7717b4fb4a9632494a`; its older delivery checkpoint below is historical.

### Historical delivery checkpoint before TASK-00007

TASK-00003/00004/00006 have independent acceptance and QA PASS at `d62fb30`; Land reconciled TASK-00017's accepted
runtime controls with unchanged package entries and application diff. Their fresh PHP 8.5.12 build and compatibility
checks passed. Combined [PR #16](https://github.com/johnnickell/project-slim/pull/16) merged at
`9778ee53aeda451c7993caee81feae72f604aa0b` on 2026-10-24; no merge request remains.
[TASK-00017](tasks/00017-TASK.md) is merged through [PR #15](https://github.com/johnnickell/project-slim/pull/15)
at `922b55f`. TASK-00002's independent acceptance and QA PASS apply to
`f2312e78ccc7f9e35068e7d45e488f7bf9ce87df`; [PR #17](https://github.com/johnnickell/project-slim/pull/17)
is open for human review and merge. The [TASK Board](tickets/BOARD.md) owns the current execution frontier.

<!-- planning:active-epics:start -->
| Epic | Target | Status | Location |
| --- | --- | --- | --- |
| [EPIC-00004 — Adopt the shared React account and administration frontend](epics/00004-EPIC.md) | Slim-local human accounts and administration | ready-for-agent | live |
| [EPIC-00005 — Complete Slim's local AccessControl starter](epics/00005-EPIC.md) | Complete local AccessControl starter | ready-for-agent | live |
<!-- planning:active-epics:end -->

## Access Control adoption sequence

1. Finish the independent tooling work already planned, including [shared PHP tooling](tasks/00066-TASK.md) and
   its [preview follow-up](tasks/00068-TASK.md), under their own prerequisites. Keep runtime, transport and private
   OpenAPI work separately routable. [PostgreSQL migrations](tasks/00037-TASK.md) still precede
   [shared audit persistence](tasks/00039-TASK.md); neither waits for bootstrap.
2. Make [atomic Super Admin bootstrap](tasks/00038-TASK.md) the first product cutover. Keep it on hold for Slim
   approval, its migration and audit dependencies, independently qualified Symfony evidence and the exact
   supplier pin. It supersedes the [issuance-only refactor](tasks/00054-TASK.md). Use the
   [current account procedure](../docs/engineering/LOCAL_ACCOUNT.md) and keep shipped behavior until Slim
   verifies the replacement on its own host.
3. Pair each later [user administration use case](tickets/00018-TICKET.md) and directly overlapping follow-up with
   the matching Access Control TASK. Record the package revision, reusable evidence, and remaining Slim differences
   before scheduling; do not copy package behavior into Slim to get ahead of the supplier. Keep Slim's public
   HTTP and React contracts and prove parity on its own persistence and runtime. An upstream pass alone is not
   Slim acceptance, and these plans do not authorize implementation.

## Route to 1.0

1. Build on the integrated workflow, ownership/composition, dependency and planning slices. All records use
   EPIC/TICKET/TASK; [MIGRATION.md](MIGRATION.md) preserves provenance. [TASK-00002](tasks/00002-TASK.md) supplies
   explicit generation, read-only drift checks and new-only archive tooling; it performs no archives.
2. Continue the suite/gate slices after TASK-00007's bounded runtime implementation under the
   [adoption amendment](epics/00001-EPIC.md#current-adoption-amendment--2026-10-24).
   TASK-00016 is wontfix as a duplicate path; Agent OS's all-suite Domain/Application line coverage with separate
   suite attribution and visible Adapter gaps is implemented by TASK-00008's shared single-run test command;
   absent business layers are N/A. [TASK-00009](tasks/00009-TASK.md#post-merge-reconciliation--pr-20) records the
   expanded gate's verified local/hosted acceptance, final delivery and integration.
3. Transition to the accepted architecture, HTTP, testing, gate, planning, and review model.
   [TASK-00005](tasks/00005-TASK.md) has retired framework certification, its readers and tests; the single-lock
   build passes. Continue the remaining alignment without restoring that machinery.
4. Keep dependency updates under explicit maintenance. The earlier Common v1.4.0 / AccessControl v0.8.0
   qualification is historical; the Common 2 trial did not change the current application lock. The starter's
   [safe HTTP contract](../docs/engineering/HTTP.md) uses the released middleware; future versioned API decisions
   remain with [WF-003](wayfinder/tickets/WF-003-slim-adr-and-openapi-contract.md).
   [EPIC-00004](epics/00004-EPIC.md) adopts the published React account frontend for the bounded human-account slice,
   not a copied SPA or Agent OS domain. WF-002 records the approved local runtime contract. The broader
   [AccessControl map](wayfinder/slim-access-control-application-map.md#implementation-handoff) links the approved
   [follow-on EPIC](epics/00005-EPIC.md), accepted requirements and approved TASKs. The map is closed; implementation
   remains with the Board.
5. Use the [released-pair qualification](tasks/00013-TASK.md#qualification-result) as input to
   [TASK-00038](tasks/00038-TASK.md). The trial installs the pair and identifies the cache change needed at adoption;
   it does not clear the cutover holds above or authorize a release.

## Completed / Released

Status projections are not release assertions. Refresh explicitly with `./bin/planning-check --write`;
`./bin/planning-check` and the build check without writing.

<!-- planning:closed-epics:start -->
| Epic | Target | Status | Location |
| --- | --- | --- | --- |
| [EPIC-00001 — Align Engineering and Delivery](epics/00001-EPIC.md) | unversioned | done | live |
| [EPIC-00002 — Governed Slim Starter Foundation](epics/00002-EPIC.md) | Historical foundation; no release target | done | live |
| [EPIC-00003 — Fight Common Adoption Continuity](epics/00003-EPIC.md) | Qualify Common 2 with AccessControl | done | live |
<!-- planning:closed-epics:end -->

[TASK-00017](tasks/00017-TASK.md) requires and executes PHP 8.5.12, rejects stale/unavailable runtimes, preserved
all locked package entries in its repair and passed root HTTP plus 26 tests / 152 assertions. Temporary session-upload
startup mitigation is documented. Independent Review accepted and QA passed;
[PR #15](https://github.com/johnnickell/project-slim/pull/15) is merged. No deployment is claimed.

[EPIC-00002 — Governed Slim Starter Foundation](epics/00002-EPIC.md) groups the historical completed foundation:
[TASK-00011](tasks/00011-TASK.md) retains local/hosted build receipts, not fresh verification of this change.

[TICKET-00015](tickets/00015-TICKET.md) / [TASK-00015](tasks/00015-TASK.md) are wontfix: the bootstrap-first sequence was
superseded before implementation, not completed or released. PR #11's different lean-gate handoff remains visible
in TASK-00016, now separately superseded by the explicit 2026-10-24 scope/coverage decision, not conflated with that
history. TASK-00003/00004/00006 have independent acceptance and QA PASS and are integrated through PR #16.
Archive apply/link repair is implemented but dynamically unexercised in TASK-00002; no archive or release is claimed.
TASK-00009's required hosted gate proof is recorded in its owning TASK. Remaining epic work is not implied complete.
