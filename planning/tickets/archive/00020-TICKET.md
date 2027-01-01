---
id: TICKET-00020
epic: EPIC-00005
title: Safely prepare PostgreSQL and invite the first administrator
status: done
order:
blocked_by:
---

# Safely prepare PostgreSQL and invite the first administrator

## Problem and Outcome

A trusted operator can prepare fresh PostgreSQL storage or adopt a known existing schema without changing existing
identity or authority, then set up the first administrator by private invitation on a fresh installation.

## Bootstrap adoption decision

The [shared AccessControl baseline](https://github.com/johnnickell/fight-access-control/blob/develop/planning/tasks/00263-TASK.md)
supersedes this ticket's separate-commit bootstrap design. Do not implement that design from the original scope or
AC-02/AC-03 below. The revised [TASK-00038](../../tasks/archive/00038-TASK.md) carries the atomic adoption and its acceptance checks.
It is the first Slim product cutover after independent tooling and supersedes the issuance-only
[TASK-00054](../../tasks/archive/00054-TASK.md). The exact supplier pins and Slim's own acceptance evidence are recorded in
[TASK-00038](../../tasks/archive/00038-TASK.md). The approved cutover is reflected in the
[local account guide](../../../docs/engineering/LOCAL_ACCOUNT.md).
[TASK-00037](../../tasks/archive/00037-TASK.md) and [TASK-00039](../../tasks/archive/00039-TASK.md) retain their recorded sequence and scope.

## Original Included Use Cases

Apply explicit Slim-owned Doctrine migrations and verify the existing schema before recording a baseline. Keep SQL
mappings behind the public repository ports. First-admin setup requires explicit operator confirmation and a live
check that there is no Super Admin. Dispatch managed-policy setup, `InvitePendingUser` and `AssignRoleToUser` through
the configured bus under [WF-004](../../wayfinder/archive/tickets/WF-004-doctrine-persistence-and-bootstrap-contract.md).
Package commands keep separate commits; invitation delivery can start after its commit. Verify stored invitation,
assignment and completion evidence before reporting success. Do not expose addresses, secrets or invitation links.

## Exclusions

No new SQLite import, automatic retry or reset, outer transaction around package commands, general seeder, schema
migration that grants authority, or public registration. The existing-install grant transition is deferred.

## Dependencies and Sequencing

Reuse [TASK-00031](../../tasks/archive/00031-TASK.md)'s prepared PostgreSQL baseline and evidence for behavior it already proved.
Migration adoption and bootstrap need an isolated writable store and private delivery setup. Neither requires
completion of all local runtime changes in TICKET-00019.

## Acceptance Criteria

- [x] **AC-01:** Fresh migration and verified baseline adoption produce the expected schema and history. Unexpected
  drift refuses without stamping. Upgrade preserves identities, sessions and explicit grants; transactional failure
  leaves the prior state and history unchanged. Document safe recovery where a committed change cannot be reversed.
- [ ] **AC-02:** A confirmed fresh bootstrap records the invitation, assignment and completion. Refuse an existing
  Super Admin or failure to establish absence before dispatching writes.
- [ ] **AC-03:** A failure or uncertain result between commits is reported accurately and does not trigger replay or
  erase committed work. Required audit and its originating write commit together where applicable.

## Verification

Use isolated PostgreSQL, synthetic users and grants, and private delivery capture. Verify the fresh, upgrade, drift,
refusal and partial-result paths through owning commands; use `./bin/build` for the implementation candidate.

## Implementation Handoff

The maintainer approved [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](../../tasks/archive/00037-TASK.md)
and [TASK-00038 — Invite the first administrator through the command bus](../../tasks/archive/00038-TASK.md). The bootstrap
slice depends on the verified fresh migration path and [shared audit persistence](../../tasks/archive/00039-TASK.md);
neither requires the full local runtime.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| 7 | [TASK-00037 — Adopt versioned PostgreSQL migrations without changing authority](../../tasks/archive/00037-TASK.md) | [TICKET-00020](00020-TICKET.md) | done | — | — | archived |
| 10 | [TASK-00038 — Adopt atomic Super Admin bootstrap in Slim](../../tasks/archive/00038-TASK.md) | [TICKET-00020](00020-TICKET.md) | done | [TASK-00037](../../tasks/archive/00037-TASK.md), [TASK-00039](../../tasks/archive/00039-TASK.md), [TASK-00013](../../tasks/archive/00013-TASK.md) | — | archived |
<!-- planning:children:end -->

## Progress

[TASK-00037](../../tasks/archive/00037-TASK.md) completed AC-01 with independent Review and PostgreSQL QA.
[TASK-00038](../../tasks/archive/00038-TASK.md) completed the revised atomic bootstrap with independent Review and QA.
The original bootstrap criteria remain historical as described above.
