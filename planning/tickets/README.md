# Requirements

TICKETs own requirements under an EPIC and decompose into separately approved TASKs; they are not executable work.
Only EPIC/TICKET/TASK is supported. [MIGRATION.md](../MIGRATION.md) accounts for old PRD/T-ticket history without parser
aliases or duplicate status authorities. [CONVENTIONS.md](../CONVENTIONS.md) defines the schema and tooling boundaries.

Status, priority and dependencies belong to records. Explicit `./bin/planning-check --write` refreshes the marked
projection; default validation is read-only and rejects drift. The [TASK Board](../tasks/BOARD.md) is the execution entrypoint.
Dependency history is distinct from unfinished blockers; requirement blockers are never copied onto every child TASK.

<!-- planning:index:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | [TICKET-00007 — Consistent Planning and Independent Review](archive/00007-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | — | — | archived |
| 2 | [TICKET-00008 — Explicit Application Ownership and PHP Standards](archive/00008-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | — | — | archived |
| 3 | [TICKET-00009 — Single-Lock Development Without Framework Certification](archive/00009-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | — | — | archived |
| 4 | [TICKET-00010 — Qualified Released Dependency Baseline](archive/00010-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | [TICKET-00009](archive/00009-TICKET.md) | — | archived |
| 5 | [TICKET-00011 — Reproducible Runtime and One Quality Gate](archive/00011-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | [TICKET-00007](archive/00007-TICKET.md), [TICKET-00008](archive/00008-TICKET.md), [TICKET-00009](archive/00009-TICKET.md), [TICKET-00010](archive/00010-TICKET.md) | — | archived |
| 6 | [TICKET-00012 — Safe and Predictable HTTP Failures](archive/00012-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | done | [TICKET-00008](archive/00008-TICKET.md), [TICKET-00010](archive/00010-TICKET.md), [TICKET-00011](archive/00011-TICKET.md) | — | archived |
| — | [TICKET-00013 — Slim Starter Product and Walking-Slice Acceptance](archive/00013-TICKET.md) | [EPIC-00002](../epics/archive/00002-EPIC.md) | done | — | — | archived |
| — | [TICKET-00014 — Fight Common Version Adoption and Support Evidence](archive/00014-TICKET.md) | [EPIC-00003](../epics/archive/00003-EPIC.md) | done | — | — | archived |
| — | [TICKET-00015 — Planning and Review Transition for Engineering Alignment](archive/00015-TICKET.md) | [EPIC-00001](../epics/archive/00001-EPIC.md) | wontfix | — | — | archived |
| — | [TICKET-00016 — Activate and use a local account](archive/00016-TICKET.md) | [EPIC-00004](../epics/archive/00004-EPIC.md) | done | [TICKET-00012](archive/00012-TICKET.md) | — | archived |
| — | [TICKET-00017 — Manage Roles and inspect Permissions](archive/00017-TICKET.md) | [EPIC-00004](../epics/archive/00004-EPIC.md) | done | [TICKET-00016](archive/00016-TICKET.md) | — | archived |
| — | [TICKET-00018 — Invite and administer users](archive/00018-TICKET.md) | [EPIC-00004](../epics/archive/00004-EPIC.md) | done | [TICKET-00016](archive/00016-TICKET.md), [TICKET-00017](archive/00017-TICKET.md) | — | archived |
| — | [TICKET-00019 — Run the isolated local starter](archive/00019-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | wontfix | — | — | archived |
| — | [TICKET-00020 — Safely prepare PostgreSQL and invite the first administrator](archive/00020-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | done | — | — | archived |
| — | [TICKET-00021 — Audit sensitive account changes and limit reset requests](archive/00021-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | done | — | — | archived |
| — | [TICKET-00022 — Generate and serve the private API contract](archive/00022-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | wontfix | — | — | archived |
| — | [TICKET-00023 — Recover pending credential delivery](archive/00023-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | wontfix | — | — | archived |
| — | [TICKET-00024 — Refresh authorized account views through Mercure](archive/00024-TICKET.md) | [EPIC-00005](../epics/archive/00005-EPIC.md) | wontfix | — | — | archived |
<!-- planning:index:end -->

## Delivery and provenance

TASK-00001's accepted reconciliation merged through PR #12 at `eec7d06`.
TASK-00003/00004/00006 have independent acceptance and QA PASS; combined
[PR #16](https://github.com/johnnickell/project-slim/pull/16) merged at `9778ee53aeda451c7993caee81feae72f604aa0b`.
TICKET-00008/00010 completed with their sole children. TASK-00016's scope/coverage conflict was resolved by the explicit
adoption amendment, not by schema conversion. TASK-00002 supplies generation/archive tooling and completes
TICKET-00007 only after its required local acceptance verification; review, QA and publication remain separate.

Old IDs are provenance only. New-schema archive tooling requires an explicit request and reviewed dry run before
apply; no migration or completion authorizes an archive. TASK-00002 performs none and discloses unexercised apply paths.
