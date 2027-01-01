# Roadmap

## Current release priority

[TASK-00038](tasks/00038-TASK.md) completed Slim's atomic bootstrap cutover with Common v2.2.0 and AccessControl
v0.13.0. Slim qualified its own native command after Symfony. Bootstrap records permanent evidence in its own table,
separate from the [transactional audit store](tasks/00039-TASK.md). Existing database and authorization boundaries
still apply.

The [shared validation exporter](tasks/00072-TASK.md) for existing account forms has passed independent
Review and QA. The [TASK Board](tickets/BOARD.md) owns execution order.

Follow the [AccessControl feature sequence](https://github.com/johnnickell/fight-access-control/blob/develop/planning/epics/00022-EPIC.md)
one operation at a time through v1.0.0. Next come invitations and activation. Create work only for a real gap.

[Previous release plan and decisions](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/ROADMAP.md)

## Access Control adoption sequence

Use the [current release priority](#current-release-priority).

## Current execution

<!-- planning:execution:start -->
| Route | TASK | Status | Unfinished blockers |
| --- | --- | --- | --- |
| Ready Frontier | [TASK-00073 — Restrict Slim bootstrap to the first User and align recovery](tasks/00073-TASK.md) | ready-for-agent | — |
<!-- planning:execution:end -->

## In progress

<!-- planning:active-epics:start -->
None.
<!-- planning:active-epics:end -->

## Completed / Released

<!-- planning:closed-epics:start -->
| Epic | Target | Status | Location |
| --- | --- | --- | --- |
| [EPIC-00001 — Align Engineering and Delivery](epics/00001-EPIC.md) | unversioned | done | live |
| [EPIC-00002 — Governed Slim Starter Foundation](epics/00002-EPIC.md) | Historical foundation; no release target | done | live |
| [EPIC-00003 — Fight Common Adoption Continuity](epics/00003-EPIC.md) | Qualify Common 2 with AccessControl | done | live |
| [EPIC-00004 — Adopt the shared React account and administration frontend](epics/00004-EPIC.md) | Slim-local human accounts and administration | done | live |
| [EPIC-00005 — Complete Slim's local AccessControl starter](epics/00005-EPIC.md) | Complete local AccessControl starter | done | live |
<!-- planning:closed-epics:end -->
