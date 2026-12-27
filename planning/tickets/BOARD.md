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
| Ready Frontier | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](../tasks/00037-TASK.md) | ready-for-agent | — |
<!-- planning:next:end -->

## Now

Ship PostgreSQL migrations in [TASK-00037](../tasks/00037-TASK.md), then transactional audit in [TASK-00039](../tasks/00039-TASK.md) and the CLI in [TASK-00038](../tasks/00038-TASK.md).
See the [release plan](../ROADMAP.md#current-release-priority) and [earlier decisions](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tickets/BOARD.md).

## Active Work

<!-- planning:active:start -->
None.
<!-- planning:active:end -->

## Current Planning Handoff

Use the [Access Control adoption sequence](../ROADMAP.md#access-control-adoption-sequence).

## Wayfinder Review

[Slim AccessControl Application](../wayfinder/slim-access-control-application-map.md) is closed. WF-001 through
WF-010 are closed and the approved EPIC, TICKETs and TASKs are linked. There is no decision frontier.
Existing TASK priorities are unchanged.

## Ready Frontier

Completed edges remain history, not blockers. Readiness never grants execution authority automatically.

<!-- planning:ready:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 7 | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](../tasks/00037-TASK.md) | [TICKET-00020](00020-TICKET.md) | ready-for-agent | — | — | live |
<!-- planning:ready:end -->

## Waiting

Unfinished TASK dependencies derive waiting state.

<!-- planning:waiting:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 8 | [TASK-00039 — Persist required audit with shipped account changes](../tasks/00039-TASK.md) | [TICKET-00021](00021-TICKET.md) | ready-for-agent | [TASK-00037](../tasks/00037-TASK.md) | [TASK-00037](../tasks/00037-TASK.md) | live |
| 10 | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](../tasks/00038-TASK.md) | [TICKET-00020](00020-TICKET.md) | ready-for-agent | [TASK-00037](../tasks/00037-TASK.md), [TASK-00039](../tasks/00039-TASK.md), [TASK-00013](../tasks/00013-TASK.md) | [TASK-00037](../tasks/00037-TASK.md), [TASK-00039](../tasks/00039-TASK.md) | live |
| 11 | [TASK-00072 — Use Fight Common for Slim account input and form validation](../tasks/00072-TASK.md) | Standalone chore | ready-for-agent | [TASK-00038](../tasks/00038-TASK.md) | [TASK-00038](../tasks/00038-TASK.md) | live |
<!-- planning:waiting:end -->

Requirement-level dependencies are not automatically blockers on every child TASK. Completed TASK edges stay in
metadata as history, not unresolved blockers. TASK-00016's scope/coverage decision is resolved; its implementation
belongs to TASK-00008/00009, not a duplicate gate.

## Needs Info

<!-- planning:info:start -->
None.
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
| 1 | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](../tasks/00066-TASK.md) | Standalone chore | done | — | — | live |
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
| 6 | [TASK-00013 — Qualify Common 2 and AccessControl together in Slim](../tasks/00013-TASK.md) | [TICKET-00014](00014-TICKET.md) | done | — | — | live |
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
| — | [TASK-00054 — Reuse AccessControl invitation issuance in Slim first-admin setup](../tasks/00054-TASK.md) | Standalone chore | wontfix | — | — | live |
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
