# Implementation TASKs

The human maintainer approved the ten-slice decomposition of EPIC-00001. These records own implementation scope,
status, priority and TASK blockers. Readiness is not permission to begin implementation; confirm the execution
request and checkout/worktree choice first. Blocking is derived from unfinished edges, not stored as a status.

The [TASK Board](../tickets/BOARD.md) is the one execution entrypoint. This inventory includes all live and archived
TASKs, not a second execution frontier. Refresh marked projections explicitly with `./bin/planning-check --write`;
default validation rejects drift without writing. See [CONVENTIONS.md](../CONVENTIONS.md) and
[MIGRATION.md](../MIGRATION.md). Old IDs are not executable aliases.

<!-- planning:index:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | [TASK-00001 — Migrate Planning to the New Schema](00001-TASK.md) | [TICKET-00007](../tickets/00007-TICKET.md) | done | — | — | live |
| 1 | [TASK-00017 — Require and Verify the Patched PHP Runtime](00017-TASK.md) | Standalone bug | done | — | — | live |
| 1 | [TASK-00031 — Migrate Slim account persistence to PostgreSQL](00031-TASK.md) | Standalone chore | done | [TASK-00021](00021-TASK.md) | — | live |
| 1 | [TASK-00032 — Keep Slim account navigation in one React document](00032-TASK.md) | Standalone bug | done | [TASK-00019](00019-TASK.md) | — | live |
| 1 | [TASK-00048 — Align Slim messaging and dependency rules with the PHP standard](00048-TASK.md) | Standalone chore | done | — | — | live |
| 1 | [TASK-00058 — Pilot isolated Slim checkouts outside the shared web mount](00058-TASK.md) | Standalone chore | done | — | — | live |
| 1 | [TASK-00064 — Let Slim finish beside a missing unrelated Docker bind](00064-TASK.md) | Standalone bug | wontfix | — | — | live |
| 1 | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](00066-TASK.md) | Standalone chore | done | — | — | live |
| 1 | [TASK-00067 — Require PHP 8.5.14 for the Slim starter](00067-TASK.md) | Standalone chore | done | — | — | live |
| 2 | [TASK-00002 — Generate Planning Views Safely](00002-TASK.md) | [TICKET-00007](../tickets/00007-TICKET.md) | done | [TASK-00001](00001-TASK.md) | — | live |
| 2 | [TASK-00049 — Align Slim's HTTP Action and Responder layout](00049-TASK.md) | Standalone chore | done | [TASK-00032](00032-TASK.md), [TASK-00050](00050-TASK.md) | — | live |
| 2 | [TASK-00050 — Use the shared CommandBus for Role writes](00050-TASK.md) | Standalone chore | done | [TASK-00023](00023-TASK.md) | — | live |
| 2 | [TASK-00063 — Restore layer ownership for Users directory queries](00063-TASK.md) | Standalone chore | done | [TASK-00024](00024-TASK.md) | — | live |
| 2 | [TASK-00065 — Assign Slim backlog testing and evidence collection to the QA agent](00065-TASK.md) | Standalone chore | done | — | — | live |
| 3 | [TASK-00003 — Establish Independent Review Handoffs](00003-TASK.md) | [TICKET-00007](../tickets/00007-TICKET.md) | done | [TASK-00001](00001-TASK.md) | — | live |
| 4 | [TASK-00004 — Establish Ownership and PHP Conventions](00004-TASK.md) | [TICKET-00008](../tickets/00008-TICKET.md) | done | [TASK-00001](00001-TASK.md) | — | live |
| 4 | [TASK-00060 — Keep Slim run evidence in its owning workspace](00060-TASK.md) | Standalone chore | done | [TASK-00058](00058-TASK.md) | — | live |
| 5 | [TASK-00005 — Retire Framework Certification](00005-TASK.md) | [TICKET-00009](../tickets/00009-TICKET.md) | done | [TASK-00001](00001-TASK.md) | — | live |
| 6 | [TASK-00006 — Qualify Released Dependencies](00006-TASK.md) | [TICKET-00010](../tickets/00010-TICKET.md) | done | [TASK-00005](00005-TASK.md) | — | live |
| 6 | [TASK-00013 — Qualify Common 2 and AccessControl together in Slim](00013-TASK.md) | [TICKET-00014](../tickets/00014-TICKET.md) | done | — | — | live |
| 7 | [TASK-00007 — Make Development Runtime Worktree-Safe](00007-TASK.md) | [TICKET-00011](../tickets/00011-TICKET.md) | done | [TASK-00001](00001-TASK.md) | — | live |
| 7 | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](00037-TASK.md) | [TICKET-00020](../tickets/00020-TICKET.md) | ready-for-agent | — | — | live |
| 8 | [TASK-00008 — Align Behavior Suites and Coverage](00008-TASK.md) | [TICKET-00011](../tickets/00011-TICKET.md) | done | [TASK-00006](00006-TASK.md), [TASK-00007](00007-TASK.md) | — | live |
| 8 | [TASK-00039 — Persist required audit with shipped account changes](00039-TASK.md) | [TICKET-00021](../tickets/00021-TICKET.md) | ready-for-agent | [TASK-00037](00037-TASK.md) | [TASK-00037](00037-TASK.md) | live |
| 9 | [TASK-00009 — Deliver the Canonical Quality Gate](00009-TASK.md) | [TICKET-00011](../tickets/00011-TICKET.md) | done | [TASK-00002](00002-TASK.md), [TASK-00003](00003-TASK.md), [TASK-00004](00004-TASK.md), [TASK-00008](00008-TASK.md) | — | live |
| 10 | [TASK-00010 — Sanitize HTTP Failures](00010-TASK.md) | [TICKET-00012](../tickets/00012-TICKET.md) | done | [TASK-00009](00009-TASK.md) | — | live |
| 10 | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](00038-TASK.md) | [TICKET-00020](../tickets/00020-TICKET.md) | ready-for-agent | [TASK-00037](00037-TASK.md), [TASK-00039](00039-TASK.md), [TASK-00013](00013-TASK.md) | [TASK-00037](00037-TASK.md), [TASK-00039](00039-TASK.md) | live |
| 11 | [TASK-00072 — Use Fight Common for Slim account input and form validation](00072-TASK.md) | Standalone chore | ready-for-agent | [TASK-00038](00038-TASK.md) | [TASK-00038](00038-TASK.md) | live |
| — | [TASK-00011 — Establish the Governed Slim Starter Foundation](00011-TASK.md) | [TICKET-00013](../tickets/00013-TICKET.md) | done | — | — | live |
| — | [TASK-00012 — Adopt Fight Common 1.2](00012-TASK.md) | [TICKET-00014](../tickets/00014-TICKET.md) | done | — | — | live |
| — | [TASK-00014 — Re-certify Rewritten Fight Common Candidate](00014-TASK.md) | [TICKET-00014](../tickets/00014-TICKET.md) | done | — | — | live |
| — | [TASK-00015 — Establish the Requirement, Task, and Review Planning Surface](00015-TASK.md) | [TICKET-00015](../tickets/00015-TICKET.md) | wontfix | — | — | live |
| — | [TASK-00016 — Establish the Lean Slim Pre-Submit Quality Gate](00016-TASK.md) | [TICKET-00014](../tickets/00014-TICKET.md) | wontfix | — | — | live |
| — | [TASK-00018 — Keep Delivery Handoffs Fresh After Merge](00018-TASK.md) | Standalone bug | done | — | — | live |
| — | [TASK-00019 — Activate the first administrator and sign in](00019-TASK.md) | [TICKET-00016](../tickets/00016-TICKET.md) | done | [TASK-00010](00010-TASK.md), [TASK-00029](00029-TASK.md) | — | live |
| — | [TASK-00020 — Reset and change a password](00020-TASK.md) | [TICKET-00016](../tickets/00016-TICKET.md) | done | [TASK-00019](00019-TASK.md) | — | live |
| — | [TASK-00021 — Review and revoke your own sessions](00021-TASK.md) | [TICKET-00016](../tickets/00016-TICKET.md) | done | [TASK-00019](00019-TASK.md) | — | live |
| — | [TASK-00022 — Publish authorized catalog reads and the Permissions page](00022-TASK.md) | [TICKET-00017](../tickets/00017-TICKET.md) | done | [TASK-00019](00019-TASK.md) | — | live |
| — | [TASK-00023 — Manage custom Roles and their Permissions](00023-TASK.md) | [TICKET-00017](../tickets/00017-TICKET.md) | done | [TASK-00022](00022-TASK.md) | — | live |
| — | [TASK-00024 — Browse the Users directory](00024-TASK.md) | [TICKET-00018](../tickets/00018-TICKET.md) | done | [TASK-00019](00019-TASK.md), [TASK-00032](00032-TASK.md) | — | live |
| — | [TASK-00029 — Build the branded Project Slim application shell](00029-TASK.md) | [TICKET-00016](../tickets/00016-TICKET.md) | done | — | — | live |
| — | [TASK-00051 — Batch macOS worktree cleanup checks](00051-TASK.md) | Standalone bug | done | — | — | live |
| — | [TASK-00054 — Reuse AccessControl invitation issuance in Slim first-admin setup](00054-TASK.md) | Standalone chore | wontfix | — | — | live |
<!-- planning:index:end -->

## Delivery and migrated history

TASK-00017's independently accepted and QA-passed PHP runtime repair merged through
[PR #15](https://github.com/johnnickell/project-slim/pull/15) at `922b55f`.
Land reconciled it with accepted TASK-00003/00004/00006 in combined
[PR #16](https://github.com/johnnickell/project-slim/pull/16), now merged at `9778ee53aeda451c7993caee81feae72f604aa0b`.
TASK-00001's independently accepted reconciliation merged through PR #12 at `eec7d06`.
TASK-00007 retains lifecycle modernization; this planning-tooling slice makes no runtime changes.

TASK-00011/00012/00014 retain historical completion evidence, not fresh verification.
TASK-00015 and TASK-00016 preserve different historical T-00006 sources, not duplicate identities in this schema.
TASK-00015 is the superseded, unimplemented bootstrap proposal. The 2026-10-24 adoption amendment resolves
TASK-00016's scope/coverage conflict without a duplicate gate. TASK-00008/00009 retain the adopted coverage policy;
their implementation is not claimed. TASK-00013's Common 2.0 information gate remains unresolved.

Completed blocker edges remain in source as history. No TASK is independently accepted, published or merged merely
because it appears here. Archive apply/link repair remains dynamically unexercised; no actual archive is authorized
by implementing tooling.
