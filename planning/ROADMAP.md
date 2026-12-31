# Roadmap

## Current release priority

The atomic bootstrap CLI in [TASK-00038](tasks/00038-TASK.md) records permanent bootstrap evidence in its own table.
The transactional audit store from [TASK-00039](tasks/00039-TASK.md) remains separate. See the [TASK Board](tickets/BOARD.md)
for execution order.

Use the exact Common v2.2.0 and AccessControl v0.13.0 releases pinned in [TASK-00038](tasks/00038-TASK.md).
Symfony goes first. Each host tests its native command as it ships. A separate qualification TASK or a
cross-host evidence report is no longer required. Existing database and authorization boundaries still apply.

After bootstrap, [use the shared validation exporter](tasks/00072-TASK.md) for existing account forms.

Follow the [AccessControl feature sequence](https://github.com/johnnickell/fight-access-control/blob/develop/planning/epics/00022-EPIC.md)
one operation at a time through v1.0.0. Next come invitations and activation. Create work only for a real gap.

[Previous release plan and decisions](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/ROADMAP.md)

## Access Control adoption sequence

Use the [current release priority](#current-release-priority).

## Current execution

<!-- planning:execution:start -->
| Route | TASK | Status | Unfinished blockers |
| --- | --- | --- | --- |
| Ready Frontier | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](tasks/00038-TASK.md) | ready-for-agent | — |
<!-- planning:execution:end -->

## In progress

<!-- planning:active-epics:start -->
| Epic | Target | Status | Location |
| --- | --- | --- | --- |
| [EPIC-00005 — Complete Slim's local AccessControl starter](epics/00005-EPIC.md) | Complete local AccessControl starter | ready-for-agent | live |
<!-- planning:active-epics:end -->

## Completed / Released

<!-- planning:closed-epics:start -->
| Epic | Target | Status | Location |
| --- | --- | --- | --- |
| [EPIC-00001 — Align Engineering and Delivery](epics/00001-EPIC.md) | unversioned | done | live |
| [EPIC-00002 — Governed Slim Starter Foundation](epics/00002-EPIC.md) | Historical foundation; no release target | done | live |
| [EPIC-00003 — Fight Common Adoption Continuity](epics/00003-EPIC.md) | Qualify Common 2 with AccessControl | done | live |
| [EPIC-00004 — Adopt the shared React account and administration frontend](epics/00004-EPIC.md) | Slim-local human accounts and administration | done | live |
<!-- planning:closed-epics:end -->
