# TASK Execution Board

## Routing index

Read only current human decisions and active work below; otherwise the first ready TASK.
Use [lightweight routing](../CONVENTIONS.md#lightweight-work-routing) for validation and evidence limits.
[Wayfinder status and frontiers](../wayfinder/README.md) answer the decision-routing question.
Use the [Roadmap](../ROADMAP.md) and current handoffs for planning phases; do not infer full decomposition from closed maps.
Read the referenced current section, not the full historical record. Missing handoff/phase needs owner input.

Record metadata owns status, priority, and blockers. Marked sections are generated TASK-only views.
Use `./bin/planning-check --write` to refresh explicitly; `./bin/planning-check` rejects drift without writing.
Requirements are not executable work; see the [requirement index](README.md). [MIGRATION.md](../MIGRATION.md) distinguishes historical source identities, not execution aliases.

## "What's Next?" Contract

1. **Human decision:** return the item under **Now** when it still requires judgment.
2. **Implementation:** return all TASKs under **Active Work**; only when none are active, return the first TASK under
   **Ready Frontier**. Report none when both sections are empty.
3. If unqualified, return both targets. Never choose by number alone or treat completed dependency edges as unresolved.

## Current TASK Routing

<!-- planning:next:start -->
| Route | TASK | Status | Unfinished blockers |
| --- | --- | --- | --- |
| Needs Info / Human Action | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](../tasks/00066-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](../tasks/00038-TASK.md) | needs-info | [TASK-00037](../tasks/00037-TASK.md), [TASK-00039](../tasks/00039-TASK.md) |
| Needs Info / Human Action | [TASK-00013 — Prepare Fight Common 2.0 Migration](../tasks/00013-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00025 — Invite users and recover pending invitations](../tasks/00025-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00026 — Enable, disable, and restore users](../tasks/00026-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00027 — Assign and remove user roles](../tasks/00027-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00028 — Revoke another user's session with audit](../tasks/00028-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00030 — Make Slim account storage and delivery configurable across environments](../tasks/00030-TASK.md) | needs-triage | — |
| Needs Info / Human Action | [TASK-00033 — Keep Slim startup and account setup on the enrolled checkout origin](../tasks/00033-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00040 — Limit password-reset requests without revealing accounts](../tasks/00040-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00043 — Recover credential delivery on demand](../tasks/00043-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00046 — Refresh Roles and Role–Permission views after committed changes](../tasks/00046-TASK.md) | needs-info | [TASK-00045](../tasks/00045-TASK.md) |
| Needs Info / Human Action | [TASK-00047 — Refresh Users and User–Role views after committed changes](../tasks/00047-TASK.md) | needs-info | [TASK-00045](../tasks/00045-TASK.md), [TASK-00025](../tasks/00025-TASK.md), [TASK-00026](../tasks/00026-TASK.md), [TASK-00027](../tasks/00027-TASK.md) |
| Needs Info / Human Action | [TASK-00055 — Reuse AccessControl principal resolution where Slim has parity](../tasks/00055-TASK.md) | needs-info | [TASK-00053](../tasks/00053-TASK.md) |
| Needs Info / Human Action | [TASK-00056 — Reuse AccessControl Role and Permission catalog reads](../tasks/00056-TASK.md) | needs-info | [TASK-00053](../tasks/00053-TASK.md) |
| Needs Info / Human Action | [TASK-00059 — Move Role write transactions behind the command handlers](../tasks/00059-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00061 — Retire the Slim file backlog at hosted activation](../tasks/00061-TASK.md) | needs-info | — |
| Needs Info / Human Action | [TASK-00068 — Pin Slim v3 preview without enrolling standalone reads](../tasks/00068-TASK.md) | needs-info | [TASK-00066](../tasks/00066-TASK.md) |
| Ready Frontier | [TASK-00034 — Start and stop the isolated web and PostgreSQL runtime](../tasks/00034-TASK.md) | ready-for-agent | — |
<!-- planning:next:end -->

## Now

Current merge observation (2026-10-26): [PR #19](https://github.com/johnnickell/project-slim/pull/19) merged at
`d0977d7aeded776b6bb4ccf9a316f99ff25f5840` (`2026-10-25T04:56:29Z`) and PR #21 at
`16d82ea503e50ddbc42ca3c877ce244eb6e56293` (`2026-10-25T19:43:05Z`), both locally integrated in this base.
No merge or routine cleanup request remains; the checkpoints below remain history. TASK-00018's marker retirement
retains exact evidence. No new acceptance/QA/hosted result or unrelated planning decision is inferred.

Before scheduling the [bootstrap cutover](../tasks/00038-TASK.md), the Slim owner still needs to approve its
revised scope. The issuance-only [TASK-00054](../tasks/00054-TASK.md) is superseded; the remaining prerequisites
are recorded on TASK-00038. The
[Roadmap](../ROADMAP.md#access-control-adoption-sequence) records the sequence; use generated TASK routing above,
not older checkpoints below, for current actions. [TASK-00009's post-merge reconciliation](../tasks/00009-TASK.md#post-merge-reconciliation--pr-20)
records its completed delivery and integration. [Land closeout](../CONVENTIONS.md#publication-closeout) preserves
these historical facts without a tracked pending-merge queue or recurring post-merge planning chore.

### Historical TASK-00008 host-boundary closeout

[TASK-00008's OWNER-01 revision](../tasks/00008-TASK.md#current-owner-01-host-boundary-revision--2026-10-25)
is independently accepted and behaviorally QA-passed for C `54e8a995df8c3a4494d70b658c8848d464c87e57`.
This D administrative closeout synchronizes current handoffs; publication and final live verification of existing
[PR #19](https://github.com/johnnickell/project-slim/pull/19) are Land delivery actions recorded in its ignored
receipt and PR body. No new human scope decision is needed. TASK-00009 stays first ready and separately invoked.
TICKET-00011/EPIC-00001 remain open; hosted final integration is outstanding and WF-002 remains paused.

### Historical original TASK-00008 acceptance and publication

[TASK-00008](../tasks/00008-TASK.md#completion-notes) is independently accepted and behavioral-QA passed for
candidate `556adc5`; [PR #19](https://github.com/johnnickell/project-slim/pull/19) is ready for human review and
merge. It retains 30 tests / 98 assertions in one execution with separate suite attribution. No new human scope
decision is required. TASK-00009 is now the first ready implementation successor and needs its own execution
invocation; do not start it as part of TASK-00008 delivery. TICKET-00011/EPIC-00001 remain open for unfinished
gate/HTTP work and required hosted verification. WF-002 remains paused.

### Historical TASK-00007 merge reconciliation

[TASK-00007's merge reconciliation](../tasks/00007-TASK.md#current-merge-reconciliation--2026-10-25) confirms
[PR #18](https://github.com/johnnickell/project-slim/pull/18) merged into `develop` at
`690225d5a6bdb27bb6533fe8c328a3f05f98e031` on 2026-10-25. Its tree matches verified administrative closeout
`f8f82c5`; independent Review/QA remain anchored to accepted candidate `8b7a409`. No TASK-00007 delivery,
merge or new human scope decision remains. TASK-00008 — Align Behavior Suites and Coverage is the first ready
implementation successor; starting it requires its own execution invocation. TICKET-00011/EPIC-00001 remain open,
and WF-002 remains paused. The delivery-pending checkpoints below are history, not current actions.

### Historical TASK-00007 delivery checkpoint

[TASK-00007](../tasks/00007-TASK.md#independent-acceptance-and-delivery-checkpoint) is independently accepted
and QA-passed for candidate `8b7a4092de397d461fa07f910d1ff9d4aab0f3ee`; R-01 is resolved and its historical
revise report is retained. [PR #18](https://github.com/johnnickell/project-slim/pull/18) is the draft delivery PR;
administrative closeout/final-head verification is pending at this checkpoint, so no merge action is yet requested.
TASK-00008 remains the first ready implementation successor, not permission to start it. No new human scope
decision is needed. PR #17 is already integrated at base `b904efd084ed0c7222927f7717b4fb4a9632494a`; its
merge-pending statements below are retained history, not current actions.

### Historical delivery checkpoint before TASK-00007

[PR #16](https://github.com/johnnickell/project-slim/pull/16) merged into `develop` at
`9778ee53aeda451c7993caee81feae72f604aa0b` on 2026-10-24, integrating TASK-00003/00004/00006.
Their independent acceptance and QA PASS at `d62fb30`, fresh PHP 8.5.12 build (26 / 152), focused tests
(12 / 47), compatibility checks and TASK-00017 reconciliation remain historical evidence, not checks of TASK-00002.
No PR #16 merge action remains. TASK-00002 has independent Review acceptance and QA PASS (5/5 scenarios) for
candidate `f2312e78ccc7f9e35068e7d45e488f7bf9ce87df`; [PR #17](https://github.com/johnnickell/project-slim/pull/17)
is its separately authorized `develop` delivery PR. See its [current completion evidence](../tasks/00002-TASK.md#completion-notes).
Human review and merge remain separate; no PR approval, merge, archive, release, or deployment is implied.
Human review and merge of [PR #17](https://github.com/johnnickell/project-slim/pull/17) is the next action for that TASK.

The maintainer selected one-to-one non-domain adoption in [EPIC-00001](../epics/00001-EPIC.md#current-adoption-amendment--2026-10-24).
TASK-00016 is superseded as wontfix: TASK-00008/00009 own the adopted coverage/gate implementation. No policy decision
is still required there. PR #12 is already merged into `develop` at `eec7d06`.
[TASK-00017](../tasks/00017-TASK.md)'s independently accepted and QA-passed PHP 8.5.12 security repair is merged
through [PR #15](https://github.com/johnnickell/project-slim/pull/15) at `922b55f`; neither is a current merge request.

Common 2.0 remains needs-info in TASK-00013. New-only refresh and archive tooling are implemented by TASK-00002;
archive apply/link repair has not been dynamically exercised. No actual archive was requested.

## Active Work

<!-- planning:active:start -->
None.
<!-- planning:active:end -->

## Current Planning Handoff

The approved alignment decomposition and the separate [shared React EPIC](../epics/00004-EPIC.md)'s requirement and
TASK decomposition are complete. The broader [AccessControl map handoff](../wayfinder/slim-access-control-application-map.md#implementation-handoff)
separately links [EPIC-00005 — Complete Slim's local AccessControl starter](../epics/00005-EPIC.md). Its six
requirement TICKETs and their TASK decomposition are accepted and written. No planning phase remains for this
handoff; use the generated TASK sections for execution selection.
General seeding design is deferred until after the MVP; it does not block the approved TASKs.
TASK selection and blockers belong to the generated sections, not this decomposition handoff. Completed dependency
edges remain history. [TASK-00009](../tasks/00009-TASK.md#post-merge-reconciliation--pr-20) records verified delivery
and integration; its pre-publication checkpoints below are history, not current Land or human-merge requests.

### Historical original TASK-00008 planning handoff

TASK-00008's accepted, QA-passed suite/coverage outcome is published in
[PR #19](https://github.com/johnnickell/project-slim/pull/19) for human review and merge; it unblocks TASK-00009,
and completed dependency edges remain history. TICKET-00011 and EPIC-00001 stay open for their unfinished children;
final hosted gate evidence remains future work.

## Wayfinder Review

[Slim AccessControl Application](../wayfinder/slim-access-control-application-map.md) is closed. WF-001 through
WF-010 are closed and the approved EPIC, TICKETs and TASKs are linked. There is no decision frontier.
Existing TASK priorities are unchanged.

## Ready Frontier

Completed edges remain history, not blockers. Readiness never grants execution authority automatically.

<!-- planning:ready:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00034 — Start and stop the isolated web and PostgreSQL runtime](../tasks/00034-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](../tasks/00037-TASK.md) | [TICKET-00020](00020-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00041 — Export and check the private OpenAPI 3.1 contract](../tasks/00041-TASK.md) | [TICKET-00022](00022-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00052 — Use AccessControl permission metadata on Slim API Actions](../tasks/00052-TASK.md) | Standalone chore | ready-for-agent | [TASK-00049](../tasks/00049-TASK.md) | — | live |
| — | [TASK-00053 — Name Slim's remaining AccessControl PostgreSQL repositories](../tasks/00053-TASK.md) | Standalone chore | ready-for-agent | [TASK-00050](../tasks/00050-TASK.md) | — | live |
| — | [TASK-00057 — Align Slim’s canonical planning layout](../tasks/00057-TASK.md) | Standalone chore | ready-for-agent | — | — | live |
| — | [TASK-00062 — Reconcile historical Slim run evidence](../tasks/00062-TASK.md) | Standalone chore | ready-for-agent | [TASK-00060](../tasks/00060-TASK.md) | — | live |
| — | [TASK-00069 — Shorten Slim’s engineering entry and workflow guidance](../tasks/00069-TASK.md) | Standalone chore | ready-for-agent | — | — | live |
| — | [TASK-00070 — Make Slim’s architecture and operating docs current](../tasks/00070-TASK.md) | Standalone chore | ready-for-agent | — | — | live |
| — | [TASK-00071 — Check planning once per Slim build](../tasks/00071-TASK.md) | Standalone chore | ready-for-agent | — | — | live |
<!-- planning:ready:end -->

## Waiting

Unfinished TASK dependencies derive waiting state.

<!-- planning:waiting:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00035 — Operate the checkout's worker, scheduler, and private Redis](../tasks/00035-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | [TASK-00034](../tasks/00034-TASK.md) | [TASK-00034](../tasks/00034-TASK.md) | live |
| — | [TASK-00036 — Serve a private Mercure stream through Slim's gateway](../tasks/00036-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | [TASK-00034](../tasks/00034-TASK.md) | [TASK-00034](../tasks/00034-TASK.md) | live |
| — | [TASK-00039 — Persist required audit with shipped account changes](../tasks/00039-TASK.md) | [TICKET-00021](00021-TICKET.md) | ready-for-agent | [TASK-00037](../tasks/00037-TASK.md) | [TASK-00037](../tasks/00037-TASK.md) | live |
| — | [TASK-00042 — Serve authorized read-only Swagger](../tasks/00042-TASK.md) | [TICKET-00022](00022-TICKET.md) | ready-for-agent | [TASK-00041](../tasks/00041-TASK.md) | [TASK-00041](../tasks/00041-TASK.md) | live |
| — | [TASK-00044 — Schedule credential recovery without overlap](../tasks/00044-TASK.md) | [TICKET-00023](00023-TICKET.md) | ready-for-agent | [TASK-00035](../tasks/00035-TASK.md), [TASK-00043](../tasks/00043-TASK.md) | [TASK-00035](../tasks/00035-TASK.md), [TASK-00043](../tasks/00043-TASK.md) | live |
| — | [TASK-00045 — Qualify private account subscriptions](../tasks/00045-TASK.md) | [TICKET-00024](00024-TICKET.md) | ready-for-agent | [TASK-00036](../tasks/00036-TASK.md), [TASK-00022](../tasks/00022-TASK.md), [TASK-00024](../tasks/00024-TASK.md) | [TASK-00036](../tasks/00036-TASK.md) | live |
<!-- planning:waiting:end -->

Requirement-level dependencies are not automatically blockers on every child TASK. Completed TASK edges stay in
metadata as history, not unresolved blockers. TASK-00016's scope/coverage decision is resolved; its implementation
belongs to TASK-00008/00009, not a duplicate gate.

## Needs Info

TASK-00013 still needs the Common 2.0 contract, deprecation-removal inventory and migration guide.

<!-- planning:info:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](../tasks/00066-TASK.md) | Standalone chore | needs-info | — | — | live |
| 10 | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](../tasks/00038-TASK.md) | [TICKET-00020](00020-TICKET.md) | needs-info | [TASK-00037](../tasks/00037-TASK.md), [TASK-00039](../tasks/00039-TASK.md) | [TASK-00037](../tasks/00037-TASK.md), [TASK-00039](../tasks/00039-TASK.md) | live |
| — | [TASK-00013 — Prepare Fight Common 2.0 Migration](../tasks/00013-TASK.md) | [TICKET-00014](00014-TICKET.md) | needs-info | — | — | live |
| — | [TASK-00025 — Invite users and recover pending invitations](../tasks/00025-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| — | [TASK-00026 — Enable, disable, and restore users](../tasks/00026-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| — | [TASK-00027 — Assign and remove user roles](../tasks/00027-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md), [TASK-00022](../tasks/00022-TASK.md) | — | live |
| — | [TASK-00028 — Revoke another user's session with audit](../tasks/00028-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| — | [TASK-00030 — Make Slim account storage and delivery configurable across environments](../tasks/00030-TASK.md) | Standalone chore | needs-triage | — | — | live |
| — | [TASK-00033 — Keep Slim startup and account setup on the enrolled checkout origin](../tasks/00033-TASK.md) | Standalone bug | needs-info | — | — | live |
| — | [TASK-00040 — Limit password-reset requests without revealing accounts](../tasks/00040-TASK.md) | [TICKET-00021](00021-TICKET.md) | needs-info | — | — | live |
| — | [TASK-00043 — Recover credential delivery on demand](../tasks/00043-TASK.md) | [TICKET-00023](00023-TICKET.md) | needs-info | — | — | live |
| — | [TASK-00046 — Refresh Roles and Role–Permission views after committed changes](../tasks/00046-TASK.md) | [TICKET-00024](00024-TICKET.md) | needs-info | [TASK-00045](../tasks/00045-TASK.md), [TASK-00023](../tasks/00023-TASK.md) | [TASK-00045](../tasks/00045-TASK.md) | live |
| — | [TASK-00047 — Refresh Users and User–Role views after committed changes](../tasks/00047-TASK.md) | [TICKET-00024](00024-TICKET.md) | needs-info | [TASK-00045](../tasks/00045-TASK.md), [TASK-00025](../tasks/00025-TASK.md), [TASK-00026](../tasks/00026-TASK.md), [TASK-00027](../tasks/00027-TASK.md) | [TASK-00045](../tasks/00045-TASK.md), [TASK-00025](../tasks/00025-TASK.md), [TASK-00026](../tasks/00026-TASK.md), [TASK-00027](../tasks/00027-TASK.md) | live |
| — | [TASK-00055 — Reuse AccessControl principal resolution where Slim has parity](../tasks/00055-TASK.md) | Standalone chore | needs-info | [TASK-00053](../tasks/00053-TASK.md) | [TASK-00053](../tasks/00053-TASK.md) | live |
| — | [TASK-00056 — Reuse AccessControl Role and Permission catalog reads](../tasks/00056-TASK.md) | Standalone chore | needs-info | [TASK-00053](../tasks/00053-TASK.md) | [TASK-00053](../tasks/00053-TASK.md) | live |
| — | [TASK-00059 — Move Role write transactions behind the command handlers](../tasks/00059-TASK.md) | Standalone chore | needs-info | [TASK-00050](../tasks/00050-TASK.md) | — | live |
| — | [TASK-00061 — Retire the Slim file backlog at hosted activation](../tasks/00061-TASK.md) | Standalone chore | needs-info | [TASK-00058](../tasks/00058-TASK.md) | — | live |
| — | [TASK-00068 — Pin Slim v3 preview without enrolling standalone reads](../tasks/00068-TASK.md) | Standalone chore | needs-info | [TASK-00066](../tasks/00066-TASK.md) | [TASK-00066](../tasks/00066-TASK.md) | live |
<!-- planning:info:end -->

## Recently Closed / Done

Completion alone never implies independent acceptance, publication or merge. Each TASK retains its outcome and
delivery evidence; `wontfix` is closure without implementation. The pre-generation outcome inventory below is
preserved as historical narrative, not a second status authority.

<!-- planning:closed:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | [TASK-00001 — Migrate Planning to the New Schema](../tasks/00001-TASK.md) | [TICKET-00007](00007-TICKET.md) | done | — | — | live |
| 1 | [TASK-00017 — Require and Verify the Patched PHP Runtime](../tasks/00017-TASK.md) | Standalone bug | done | — | — | live |
| 1 | [TASK-00031 — Migrate Slim account persistence to PostgreSQL](../tasks/00031-TASK.md) | Standalone chore | done | [TASK-00021](../tasks/00021-TASK.md) | — | live |
| 1 | [TASK-00032 — Keep Slim account navigation in one React document](../tasks/00032-TASK.md) | Standalone bug | done | [TASK-00019](../tasks/00019-TASK.md) | — | live |
| 1 | [TASK-00048 — Align Slim messaging and dependency rules with the PHP standard](../tasks/00048-TASK.md) | Standalone chore | done | — | — | live |
| 1 | [TASK-00058 — Pilot isolated Slim checkouts outside the shared web mount](../tasks/00058-TASK.md) | Standalone chore | done | — | — | live |
| 1 | [TASK-00064 — Let Slim finish beside a missing unrelated Docker bind](../tasks/00064-TASK.md) | Standalone bug | wontfix | — | — | live |
| 1 | [TASK-00067 — Require PHP 8.5.14 for the Slim starter](../tasks/00067-TASK.md) | Standalone chore | done | — | — | live |
| 2 | [TASK-00002 — Generate Planning Views Safely](../tasks/00002-TASK.md) | [TICKET-00007](00007-TICKET.md) | done | [TASK-00001](../tasks/00001-TASK.md) | — | live |
| 2 | [TASK-00049 — Align Slim's HTTP Action and Responder layout](../tasks/00049-TASK.md) | Standalone chore | done | [TASK-00032](../tasks/00032-TASK.md), [TASK-00050](../tasks/00050-TASK.md) | — | live |
| 2 | [TASK-00050 — Use the shared CommandBus for Role writes](../tasks/00050-TASK.md) | Standalone chore | done | [TASK-00023](../tasks/00023-TASK.md) | — | live |
| 2 | [TASK-00063 — Restore layer ownership for Users directory queries](../tasks/00063-TASK.md) | Standalone chore | done | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| 2 | [TASK-00065 — Assign Slim backlog testing and evidence collection to the QA agent](../tasks/00065-TASK.md) | Standalone chore | done | — | — | live |
| 3 | [TASK-00003 — Establish Independent Review Handoffs](../tasks/00003-TASK.md) | [TICKET-00007](00007-TICKET.md) | done | [TASK-00001](../tasks/00001-TASK.md) | — | live |
| 4 | [TASK-00004 — Establish Ownership and PHP Conventions](../tasks/00004-TASK.md) | [TICKET-00008](00008-TICKET.md) | done | [TASK-00001](../tasks/00001-TASK.md) | — | live |
| 4 | [TASK-00060 — Keep Slim run evidence in its owning workspace](../tasks/00060-TASK.md) | Standalone chore | done | [TASK-00058](../tasks/00058-TASK.md) | — | live |
| 5 | [TASK-00005 — Retire Framework Certification](../tasks/00005-TASK.md) | [TICKET-00009](00009-TICKET.md) | done | [TASK-00001](../tasks/00001-TASK.md) | — | live |
| 6 | [TASK-00006 — Qualify Released Dependencies](../tasks/00006-TASK.md) | [TICKET-00010](00010-TICKET.md) | done | [TASK-00005](../tasks/00005-TASK.md) | — | live |
| 7 | [TASK-00007 — Make Development Runtime Worktree-Safe](../tasks/00007-TASK.md) | [TICKET-00011](00011-TICKET.md) | done | [TASK-00001](../tasks/00001-TASK.md) | — | live |
| 8 | [TASK-00008 — Align Behavior Suites and Coverage](../tasks/00008-TASK.md) | [TICKET-00011](00011-TICKET.md) | done | [TASK-00006](../tasks/00006-TASK.md), [TASK-00007](../tasks/00007-TASK.md) | — | live |
| 9 | [TASK-00009 — Deliver the Canonical Quality Gate](../tasks/00009-TASK.md) | [TICKET-00011](00011-TICKET.md) | done | [TASK-00002](../tasks/00002-TASK.md), [TASK-00003](../tasks/00003-TASK.md), [TASK-00004](../tasks/00004-TASK.md), [TASK-00008](../tasks/00008-TASK.md) | — | live |
| 10 | [TASK-00010 — Sanitize HTTP Failures](../tasks/00010-TASK.md) | [TICKET-00012](00012-TICKET.md) | done | [TASK-00009](../tasks/00009-TASK.md) | — | live |
| — | [TASK-00011 — Establish the Governed Slim Starter Foundation](../tasks/00011-TASK.md) | [TICKET-00013](00013-TICKET.md) | done | — | — | live |
| — | [TASK-00012 — Adopt Fight Common 1.2](../tasks/00012-TASK.md) | [TICKET-00014](00014-TICKET.md) | done | — | — | live |
| — | [TASK-00014 — Re-certify Rewritten Fight Common Candidate](../tasks/00014-TASK.md) | [TICKET-00014](00014-TICKET.md) | done | — | — | live |
| — | [TASK-00015 — Establish the Requirement, Task, and Review Planning Surface](../tasks/00015-TASK.md) | [TICKET-00015](00015-TICKET.md) | wontfix | — | — | live |
| — | [TASK-00016 — Establish the Lean Slim Pre-Submit Quality Gate](../tasks/00016-TASK.md) | [TICKET-00014](00014-TICKET.md) | wontfix | — | — | live |
| — | [TASK-00018 — Keep Delivery Handoffs Fresh After Merge](../tasks/00018-TASK.md) | Standalone bug | done | — | — | live |
| — | [TASK-00019 — Activate the first administrator and sign in](../tasks/00019-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00010](../tasks/00010-TASK.md), [TASK-00029](../tasks/00029-TASK.md) | — | live |
| — | [TASK-00020 — Reset and change a password](../tasks/00020-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00019](../tasks/00019-TASK.md) | — | live |
| — | [TASK-00021 — Review and revoke your own sessions](../tasks/00021-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00019](../tasks/00019-TASK.md) | — | live |
| — | [TASK-00022 — Publish authorized catalog reads and the Permissions page](../tasks/00022-TASK.md) | [TICKET-00017](00017-TICKET.md) | done | [TASK-00019](../tasks/00019-TASK.md) | — | live |
| — | [TASK-00023 — Manage custom Roles and their Permissions](../tasks/00023-TASK.md) | [TICKET-00017](00017-TICKET.md) | done | [TASK-00022](../tasks/00022-TASK.md) | — | live |
| — | [TASK-00024 — Browse the Users directory](../tasks/00024-TASK.md) | [TICKET-00018](00018-TICKET.md) | done | [TASK-00019](../tasks/00019-TASK.md), [TASK-00032](../tasks/00032-TASK.md) | — | live |
| — | [TASK-00029 — Build the branded Project Slim application shell](../tasks/00029-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | — | — | live |
| — | [TASK-00051 — Batch macOS worktree cleanup checks](../tasks/00051-TASK.md) | Standalone bug | done | — | — | live |
| — | [TASK-00054 — Reuse AccessControl invitation issuance in Slim first-admin setup](../tasks/00054-TASK.md) | Standalone chore | wontfix | [TASK-00053](../tasks/00053-TASK.md) | [TASK-00053](../tasks/00053-TASK.md) | live |
<!-- planning:closed:end -->

### Historical outcome inventory before TASK-00002

| TASK | Parent requirement | Outcome |
| --- | --- | --- |
| [TASK-00017 — Require and Verify the Patched PHP Runtime](../tasks/00017-TASK.md) | Standalone bug | done: PHP 8.5.12, runtime rejection and temporary session mitigation; independent acceptance and QA PASS; [PR #15](https://github.com/johnnickell/project-slim/pull/15) merged at 922b55f. |
| [TASK-00003 — Establish Independent Review Handoffs](../tasks/00003-TASK.md) | [TICKET-00007](00007-TICKET.md) | done: shared workflow binding and routing walkthroughs; independent acceptance and QA PASS. |
| [TASK-00004 — Establish Ownership and PHP Conventions](../tasks/00004-TASK.md) | [TICKET-00008](00008-TICKET.md) | done: ADR/standards and sorted callable shared-bus modules; independent acceptance and QA PASS. |
| [TASK-00006 — Qualify Released Dependencies](../tasks/00006-TASK.md) | [TICKET-00010](00010-TICKET.md) | done: Common v1.4.0 / AccessControl v0.8.0 and bounded security patch; independent acceptance and QA PASS. |
| [TASK-00016 — Establish the Lean Slim Pre-Submit Quality Gate](../tasks/00016-TASK.md) | [TICKET-00014](00014-TICKET.md) | wontfix: duplicate gate scope assigned to alignment slices; Agent OS coverage policy adopted, not yet implemented. |
| [TASK-00005 — Retire Framework Certification](../tasks/00005-TASK.md) | [TICKET-00009](00009-TICKET.md) | done: certification files/readers/tests retired; single-lock build passes 26 tests / 152 assertions; review and hosted checks separate. |
| [TASK-00001 — Migrate Planning to the New Schema](../tasks/00001-TASK.md) | [TICKET-00007](00007-TICKET.md) | done: reconciled schema independently accepted at 6203941; preservation checks and canonical build pass; [PR #12](https://github.com/johnnickell/project-slim/pull/12) merged in local develop at eec7d06; no new hosted claim. |
| [TASK-00015 — Establish the Requirement, Task, and Review Planning Surface](../tasks/00015-TASK.md) | [TICKET-00015](00015-TICKET.md) | wontfix: bootstrap-first sequence superseded without implementation; not PR #11's lean-gate handoff. |
| [TASK-00014 — Re-certify Rewritten Fight Common Candidate](../tasks/00014-TASK.md) | [TICKET-00014](00014-TICKET.md) | done: historical tree-equivalent candidate recertification, lock/receipt digests, and canonical build. |
| [TASK-00012 — Adopt Fight Common 1.2](../tasks/00012-TASK.md) | [TICKET-00014](00014-TICKET.md) | done: historical exact candidate/local-safe profile and receipt gates. |
| [TASK-00011 — Establish the Governed Slim Starter Foundation](../tasks/00011-TASK.md) | [TICKET-00013](00013-TICKET.md) | done: historical local/hosted gate receipts and accepted foundation handoff. |
