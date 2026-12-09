---
id: TICKET-00019
epic: EPIC-00005
title: Run the isolated local starter
status: ready-for-agent
order:
blocked_by:
---

# Run the isolated local starter

## Problem and Outcome

A developer can start, check and stop the complete local stack for the selected checkout without sharing application
or test data or touching another checkout. See [WF-002](../wayfinder/tickets/WF-002-local-development-runtime-contract.md).

## Included Use Cases

Use the owning commands to check readiness and stop the gateway, web, worker, scheduler, PostgreSQL, Redis and
Mercure services with their approved responsibilities. An operator explicitly selects a checkout; a successful
startup reports its actual HTTPS URL. This is local runtime admission and state inspection, not an account command,
query or event. The runtime never creates or changes account authority on startup.

## Exclusions

No new enrollment, DNS or trust automation, production infrastructure, application-feature workers or subscribers,
or account configuration rewrite. This requirement owns service operation, not the credential scan or hub token policy.

## Dependencies and Sequencing

Reuse the existing wrappers and checkout isolation. Reconcile overlap with [TASK-00030](../tasks/00030-TASK.md)
and [TASK-00033](../tasks/00033-TASK.md) before slicing. An actual enrolled-origin supplier prerequisite applies only
where that behavior is being verified, not to unrelated services or the unenrolled path.

## Acceptance Criteria

- [ ] **AC-01:** The selected checkout starts with private application services and separate application and test storage.
  An independently started checkout cannot read or mutate that state. The ready URL reaches only the selected app.
- [ ] **AC-02:** An invalid selection, unavailable required service or unprepared schema produces a bounded, safe
  failure without advertising readiness, repairing storage or falling back to another checkout.
- [ ] **AC-03:** Shutdown stops the selected services gracefully within the approved bounds. Teardown preserves primary
  application data and unrelated checkouts and retires only the selected, eligible worktree and test data.

## Verification

Exercise real isolated startup, refusal, readiness and teardown through the owning wrappers, then use the canonical
`./bin/build` gate for changed application behavior. Local evidence does not qualify production topology.

## Implementation Handoff

The maintainer approved three slices: [web and PostgreSQL startup](../tasks/00034-TASK.md),
[worker, scheduler and Redis lifecycle](../tasks/00035-TASK.md), and [private Mercure transport](../tasks/00036-TASK.md).
The latter two require the web runtime seam, not each other.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00034 — Start and stop the isolated web and PostgreSQL runtime](../tasks/00034-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00035 — Operate the checkout's worker, scheduler, and private Redis](../tasks/00035-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | [TASK-00034](../tasks/00034-TASK.md) | [TASK-00034](../tasks/00034-TASK.md) | live |
| — | [TASK-00036 — Serve a private Mercure stream through Slim's gateway](../tasks/00036-TASK.md) | [TICKET-00019](00019-TICKET.md) | ready-for-agent | [TASK-00034](../tasks/00034-TASK.md) | [TASK-00034](../tasks/00034-TASK.md) | live |
<!-- planning:children:end -->

## Progress

The requirement and its TASK decomposition are accepted. No implementation or runtime verification has run.
