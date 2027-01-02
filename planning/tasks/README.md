# Implementation TASKs

The human maintainer approved the ten-slice decomposition of EPIC-00001. These records own implementation scope,
status, priority and TASK blockers. Readiness is not permission to begin implementation; confirm the execution
request and checkout/worktree choice first. Blocking is derived from unfinished edges, not stored as a status.

The [TASK Board](BOARD.md) is the one execution entrypoint. This inventory includes all live and archived
TASKs, not a second execution frontier. Refresh marked projections explicitly with `./bin/planning-check --write`;
default validation rejects drift without writing. See [CONVENTIONS.md](../CONVENTIONS.md) and
[MIGRATION.md](../MIGRATION.md). Old IDs are not executable aliases.

<!-- planning:index:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | [TASK-00001 — Migrate Planning to the New Schema](archive/00001-TASK.md) | [TICKET-00007](../tickets/archive/00007-TICKET.md) | done | — | — | archived |
| 1 | [TASK-00017 — Require and Verify the Patched PHP Runtime](archive/00017-TASK.md) | Standalone bug | done | — | — | archived |
| 1 | [TASK-00031 — Migrate Slim account persistence to PostgreSQL](archive/00031-TASK.md) | Standalone chore | done | [TASK-00021](archive/00021-TASK.md) | — | archived |
| 1 | [TASK-00032 — Keep Slim account navigation in one React document](archive/00032-TASK.md) | Standalone bug | done | [TASK-00019](archive/00019-TASK.md) | — | archived |
| 1 | [TASK-00048 — Align Slim messaging and dependency rules with the PHP standard](archive/00048-TASK.md) | Standalone chore | done | — | — | archived |
| 1 | [TASK-00058 — Pilot isolated Slim checkouts outside the shared web mount](archive/00058-TASK.md) | Standalone chore | done | — | — | archived |
| 1 | [TASK-00064 — Let Slim finish beside a missing unrelated Docker bind](archive/00064-TASK.md) | Standalone bug | wontfix | — | — | archived |
| 1 | [TASK-00066 — Adopt shared PHP tools and verified Docker retirement in Slim](archive/00066-TASK.md) | Standalone chore | done | — | — | archived |
| 1 | [TASK-00067 — Require PHP 8.5.14 for the Slim starter](archive/00067-TASK.md) | Standalone chore | done | — | — | archived |
| 1 | [TASK-00073 — Restrict Slim bootstrap to the first User and align recovery](00073-TASK.md) | Standalone chore | done | — | — | live |
| 2 | [TASK-00002 — Generate Planning Views Safely](archive/00002-TASK.md) | [TICKET-00007](../tickets/archive/00007-TICKET.md) | done | [TASK-00001](archive/00001-TASK.md) | — | archived |
| 2 | [TASK-00049 — Align Slim's HTTP Action and Responder layout](archive/00049-TASK.md) | Standalone chore | done | [TASK-00032](archive/00032-TASK.md), [TASK-00050](archive/00050-TASK.md) | — | archived |
| 2 | [TASK-00050 — Use the shared CommandBus for Role writes](archive/00050-TASK.md) | Standalone chore | done | [TASK-00023](archive/00023-TASK.md) | — | archived |
| 2 | [TASK-00063 — Restore layer ownership for Users directory queries](archive/00063-TASK.md) | Standalone chore | done | [TASK-00024](archive/00024-TASK.md) | — | archived |
| 2 | [TASK-00065 — Assign Slim backlog testing and evidence collection to the QA agent](archive/00065-TASK.md) | Standalone chore | done | — | — | archived |
| 3 | [TASK-00003 — Establish Independent Review Handoffs](archive/00003-TASK.md) | [TICKET-00007](../tickets/archive/00007-TICKET.md) | done | [TASK-00001](archive/00001-TASK.md) | — | archived |
| 4 | [TASK-00004 — Establish Ownership and PHP Conventions](archive/00004-TASK.md) | [TICKET-00008](../tickets/archive/00008-TICKET.md) | done | [TASK-00001](archive/00001-TASK.md) | — | archived |
| 4 | [TASK-00060 — Keep Slim run evidence in its owning workspace](archive/00060-TASK.md) | Standalone chore | done | [TASK-00058](archive/00058-TASK.md) | — | archived |
| 5 | [TASK-00005 — Retire Framework Certification](archive/00005-TASK.md) | [TICKET-00009](../tickets/archive/00009-TICKET.md) | done | [TASK-00001](archive/00001-TASK.md) | — | archived |
| 6 | [TASK-00006 — Qualify Released Dependencies](archive/00006-TASK.md) | [TICKET-00010](../tickets/archive/00010-TICKET.md) | done | [TASK-00005](archive/00005-TASK.md) | — | archived |
| 6 | [TASK-00013 — Qualify Common 2 and AccessControl together in Slim](archive/00013-TASK.md) | [TICKET-00014](../tickets/archive/00014-TICKET.md) | done | — | — | archived |
| 7 | [TASK-00007 — Make Development Runtime Worktree-Safe](archive/00007-TASK.md) | [TICKET-00011](../tickets/archive/00011-TICKET.md) | done | [TASK-00001](archive/00001-TASK.md) | — | archived |
| 7 | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](archive/00037-TASK.md) | [TICKET-00020](../tickets/archive/00020-TICKET.md) | done | — | — | archived |
| 8 | [TASK-00008 — Align Behavior Suites and Coverage](archive/00008-TASK.md) | [TICKET-00011](../tickets/archive/00011-TICKET.md) | done | [TASK-00006](archive/00006-TASK.md), [TASK-00007](archive/00007-TASK.md) | — | archived |
| 8 | [TASK-00039 — Persist required audit with shipped account changes](archive/00039-TASK.md) | [TICKET-00021](../tickets/archive/00021-TICKET.md) | done | [TASK-00037](archive/00037-TASK.md) | — | archived |
| 9 | [TASK-00009 — Deliver the Canonical Quality Gate](archive/00009-TASK.md) | [TICKET-00011](../tickets/archive/00011-TICKET.md) | done | [TASK-00002](archive/00002-TASK.md), [TASK-00003](archive/00003-TASK.md), [TASK-00004](archive/00004-TASK.md), [TASK-00008](archive/00008-TASK.md) | — | archived |
| 10 | [TASK-00010 — Sanitize HTTP Failures](archive/00010-TASK.md) | [TICKET-00012](../tickets/archive/00012-TICKET.md) | done | [TASK-00009](archive/00009-TASK.md) | — | archived |
| 10 | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](archive/00038-TASK.md) | [TICKET-00020](../tickets/archive/00020-TICKET.md) | done | [TASK-00037](archive/00037-TASK.md), [TASK-00039](archive/00039-TASK.md), [TASK-00013](archive/00013-TASK.md) | — | archived |
| 11 | [TASK-00072 — Use Fight Common for Slim account input and form validation](archive/00072-TASK.md) | Standalone chore | done | [TASK-00038](archive/00038-TASK.md) | — | archived |
| — | [TASK-00011 — Establish the Governed Slim Starter Foundation](archive/00011-TASK.md) | [TICKET-00013](../tickets/archive/00013-TICKET.md) | done | — | — | archived |
| — | [TASK-00012 — Adopt Fight Common 1.2](archive/00012-TASK.md) | [TICKET-00014](../tickets/archive/00014-TICKET.md) | done | — | — | archived |
| — | [TASK-00014 — Re-certify Rewritten Fight Common Candidate](archive/00014-TASK.md) | [TICKET-00014](../tickets/archive/00014-TICKET.md) | done | — | — | archived |
| — | [TASK-00015 — Establish the Requirement, Task, and Review Planning Surface](archive/00015-TASK.md) | [TICKET-00015](../tickets/archive/00015-TICKET.md) | wontfix | — | — | archived |
| — | [TASK-00016 — Establish the Lean Slim Pre-Submit Quality Gate](archive/00016-TASK.md) | [TICKET-00014](../tickets/archive/00014-TICKET.md) | wontfix | — | — | archived |
| — | [TASK-00018 — Keep Delivery Handoffs Fresh After Merge](archive/00018-TASK.md) | Standalone bug | done | — | — | archived |
| — | [TASK-00019 — Activate the first administrator and sign in](archive/00019-TASK.md) | [TICKET-00016](../tickets/archive/00016-TICKET.md) | done | [TASK-00010](archive/00010-TASK.md), [TASK-00029](archive/00029-TASK.md) | — | archived |
| — | [TASK-00020 — Reset and change a password](archive/00020-TASK.md) | [TICKET-00016](../tickets/archive/00016-TICKET.md) | done | [TASK-00019](archive/00019-TASK.md) | — | archived |
| — | [TASK-00021 — Review and revoke your own sessions](archive/00021-TASK.md) | [TICKET-00016](../tickets/archive/00016-TICKET.md) | done | [TASK-00019](archive/00019-TASK.md) | — | archived |
| — | [TASK-00022 — Publish authorized catalog reads and the Permissions page](archive/00022-TASK.md) | [TICKET-00017](../tickets/archive/00017-TICKET.md) | done | [TASK-00019](archive/00019-TASK.md) | — | archived |
| — | [TASK-00023 — Manage custom Roles and their Permissions](archive/00023-TASK.md) | [TICKET-00017](../tickets/archive/00017-TICKET.md) | done | [TASK-00022](archive/00022-TASK.md) | — | archived |
| — | [TASK-00024 — Browse the Users directory](archive/00024-TASK.md) | [TICKET-00018](../tickets/archive/00018-TICKET.md) | done | [TASK-00019](archive/00019-TASK.md), [TASK-00032](archive/00032-TASK.md) | — | archived |
| — | [TASK-00029 — Build the branded Project Slim application shell](archive/00029-TASK.md) | [TICKET-00016](../tickets/archive/00016-TICKET.md) | done | — | — | archived |
| — | [TASK-00051 — Batch macOS worktree cleanup checks](archive/00051-TASK.md) | Standalone bug | done | — | — | archived |
| — | [TASK-00054 — Reuse AccessControl invitation issuance in Slim first-admin setup](archive/00054-TASK.md) | Standalone chore | wontfix | — | — | archived |
| — | [TASK-00074 — Issue an ordinary invitation through Slim HTTP](00074-TASK.md) | [TICKET-00018](../tickets/archive/00018-TICKET.md) | needs-info | — | — | live |
| — | [TASK-00075 — Inspect pending invitation delivery through Slim HTTP](00075-TASK.md) | [TICKET-00018](../tickets/archive/00018-TICKET.md) | needs-info | — | — | live |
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
