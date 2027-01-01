---
id: TICKET-00021
epic: EPIC-00005
title: Audit sensitive account changes and limit reset requests
status: done
order:
blocked_by:
---

# Audit sensitive account changes and limit reset requests

## Problem and Outcome

Sensitive account and grant changes leave durable evidence. Password-reset requests stay bounded without revealing
whether an address is registered. Fill only gaps not already required by an existing TASK.

## Included Use Cases

Cover invitation and activation, password change and reset completion, explicit session revocation, role assignments
and grant changes under [WF-005](../../wayfinder/archive/tickets/WF-005-authentication-and-account-security-contract.md) and
[WF-006](../../wayfinder/archive/tickets/WF-006-principal-and-authorization-mapping.md). Audit records identify the trusted actor,
action and affected subject, with safe correlation and restricted reasons where required. Required audit joins the
owning write transaction; a post-commit event or diagnostic is not a substitute. Keep existing exact Origin, CSRF,
live authority and target checks. Bound reset requests to three per canonical email per 15 minutes, retain existing
operation budgets, and keep the public acknowledgment generic.

## Exclusions

No audit of routine reads, audit browser or generic event feed, sign-in rewrite, session or grant expansion,
seeder implementation, or logging of credentials and raw sensitive input. Trusted client-source limits for
non-local exposure and production signing-key rotation remain separately qualified requirements.

## Dependencies and Sequencing

Use the shipped account store. Verify audit with the operation that owns the write. Reuse existing audit scope,
including [TASK-00028](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00028-TASK.md) for administrative session revocation, rather than requiring that work
again here. An audit addition to a new operation needs that operation; existing account changes can be addressed independently.

## Acceptance Criteria

- [ ] **AC-01:** Each changed sensitive operation persists its required audit with the actual state change. Audit
  failure or write rollback creates neither committed change nor a success record; other accounts are unaffected.
- [ ] **AC-02:** Known and unknown addresses receive the same safe reset acknowledgment. Repeated requests beyond
  the budget cannot create new delivery work. Admission stays committed when protected work is refused.
- [ ] **AC-03:** Logs, public errors and ordinary responses disclose neither sensitive audit fields nor credentials.
  Existing permission, target, session and safe failure behavior remains intact.

## Verification

Use focused HTTP and real PostgreSQL checks with synthetic addresses to prove commit, rollback, refusal, limits
and redaction. Run `./bin/build` for the implementation candidate; existing evidence applies only where unchanged.

## Implementation Handoff

[TASK-00039](../../tasks/archive/00039-TASK.md) supplies the shared audit persistence that [TASK-00038](../../tasks/archive/00038-TASK.md)
will reuse for bootstrap. The separate reset-request slice, [TASK-00040](https://github.com/johnnickell/project-slim/blob/5ba42392c170ce66ddf28da0e43c041091fd52c7/planning/tasks/00040-TASK.md),
was closed without implementation before its record was retired.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 8 | [TASK-00039 — Persist required audit with shipped account changes](../../tasks/archive/00039-TASK.md) | [TICKET-00021](00021-TICKET.md) | done | [TASK-00037](../../tasks/archive/00037-TASK.md) | — | archived |
<!-- planning:children:end -->

## Progress

TASK-00039 completed the account-write audit slice: the four covered writes, rollback and safe failure behavior,
and the schema upgrade passed independent Review and QA. The TICKET closes because no child TASK remains open;
that closure does not claim implementation or verification of the reset-request limit.
