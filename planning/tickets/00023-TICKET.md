---
id: TICKET-00023
epic: EPIC-00005
title: Recover pending credential delivery
status: ready-for-agent
order:
blocked_by:
---

# Recover pending credential delivery

## Problem and Outcome

Committed invitation and password-reset delivery work can recover after a process or provider interruption without
reissuing credentials or losing eligible work when a schedule tick is missed.

## Included Use Cases

A trusted operator can run one bounded recovery scan. Run the same scan once per minute on the local schedule and
skip overlap. Use public due and expired-work queries and dispatch the package delivery and expiry commands through
the configured bus. Package handlers own claim, delivery and failure handling; external delivery follows the claim
commit. Private capture is the verification provider. Follow
[WF-007](../wayfinder/tickets/WF-007-workers-scheduling-and-mercure-contract.md).

## Exclusions

No second outbox, Redis wake-up, exactly-once mail delivery promise, public status endpoint, email change, or
live inbox delivery. Do not publish credential work or provider outcomes through Mercure.

## Dependencies and Sequencing

Manual recovery uses the shipped durable invitation/reset work and a configured provider. Scheduled execution needs
the worker and scheduler seam from the local runtime requirement, not acceptance of every TICKET-00019 outcome.
Keep the actual child-level dependency when the seams are assigned.

## Acceptance Criteria

- [ ] **AC-01:** Manual and scheduled execution use the same bounded discovery and dispatch. Rolled-back or ineligible
  work is not sent, and logs and status do not expose credentials or private links.
- [ ] **AC-02:** Overlapping ticks do not run concurrent scans. After downtime or interruption, the next scan finds
  eligible committed work without a new account command or replaying missed ticks.
- [ ] **AC-03:** Temporary failure and expiry follow the public package recovery rules. Recovery does not issue a
  replacement credential or claim successful delivery without evidence.

## Verification

Use isolated PostgreSQL, synthetic recipients and private capture. Exercise overlap, restart, eligible and expired
work, and controlled provider failure through the actual manual and scheduled entry points. Run `./bin/build`.

## Implementation Handoff

The maintainer approved [TASK-00043 — Recover credential delivery on demand](../tasks/00043-TASK.md) and
[TASK-00044 — Schedule credential recovery without overlap](../tasks/00044-TASK.md). Scheduled execution reuses the
manual scan and [TASK-00035](../tasks/00035-TASK.md)'s scheduler runtime.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00043 — Recover credential delivery on demand](../tasks/00043-TASK.md) | [TICKET-00023](00023-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00044 — Schedule credential recovery without overlap](../tasks/00044-TASK.md) | [TICKET-00023](00023-TICKET.md) | ready-for-agent | [TASK-00035](../tasks/00035-TASK.md), [TASK-00043](../tasks/00043-TASK.md) | [TASK-00035](../tasks/00035-TASK.md), [TASK-00043](../tasks/00043-TASK.md) | live |
<!-- planning:children:end -->

## Progress

The requirement and both TASK slices are accepted. No implementation or runtime verification has run.
