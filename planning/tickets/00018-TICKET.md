---
id: TICKET-00018
epic: EPIC-00004
title: Invite and administer users
status: needs-info
order:
blocked_by: TICKET-00016, TICKET-00017
---

# Invite and administer users

## Problem and Outcome

Authorized administrators can invite people, recover pending invitations and administer existing accounts through
Slim. Permissions, target eligibility, durable effects and restricted audit are enforced on the server.

## Included Use Cases

- Read a bounded Users directory and safe details. Restore page, size and sort from the host URL. Validate table
  input against the allowlist and return totals from the same authorized dataset before paging.
- Issue ordinary and separately authorized elevated invitations. Read status, retry or resend when eligible, and
  correct a pending invitation address. Recover the retained record after an uncertain outcome instead of issuing
  another account. Capture mail locally after commit; an acknowledgment is not a delivery claim.
- Enable, disable and restore eligible users; assign or remove eligible roles. Separately authorize other-user
  session reads and revocation. Require the admin reason for revocation and keep it in restricted audit, atomic with
  the state change. Do not expose it in self-service results or success events.
- Use canonical package commands, safe read queries and established events as applicable. Recheck fresh permission
  and target state, protect managed Roles, tiers and last-admin access, and refetch committed state rather than
  replaying stale or unconfirmed intent.

## Exclusions

User deletion, active-account email change, public registration, external mail, Permission-definition changes,
Access Control search or filters, and realtime.

## Dependencies and Sequencing

Use the authenticated host, activation and captured mail from [TICKET-00016](00016-TICKET.md). Final acceptance
includes role assignment through the authorized Roles reads from [TICKET-00017](00017-TICKET.md). Invitation,
lifecycle and session work does not need to wait for custom-role editing. Apply only actual dependencies to child TASKs.

## Acceptance Criteria

- [ ] **AC-01:** Real browser and Slim HTTP checks prove ordinary and elevated invitation admission, activation,
  safe status and eligible recovery. After post-commit mail failure, the existing invitation remains recoverable
  and no duplicate account is issued. Use isolated synthetic identities and captures.
- [x] **AC-02:** Users lists and details expose safe data only. ID and Created sorts apply to the full authorized
  dataset with stable ties; paging and totals agree, including empty and changed totals. Copied URLs, reload and
  Back/Forward restore state without loops, stale rows or losing unrelated options. Search and filter inputs stay inert.
- [ ] **AC-03:** Permitted lifecycle and role changes commit; anonymous, underprivileged, wrong-target and stale
  requests do not mutate state. Verify managed-role, elevation, self-target and last-admin boundaries, applicable
  confirmation, and authoritative refetch.
- [ ] **AC-04:** Other-user session reads and revocation require distinct admission from self-service. Verified
  revocation takes effect, and its audit reason commits atomically with it. Check denied audit reads and omission of
  the reason from self-service results and success events.

## Verification

Use focused Slim HTTP, persistence and real browser checks, the Slim Unit-only coverage standard, `./bin/build`,
and independent Review and QA. Verify the source-backed operation contract and successful and denied outcomes on the
real Slim stack. Record confirmed local effects separately from unverified production delivery.

## Implementation Handoff

The maintainer approved the five TASK slices below. [TASK-00024](../tasks/00024-TASK.md) delivers the shared Users
list and detail reads. Keep those reads and the shipped account behavior in use. The four remaining product
slices are on hold until after the [first product cutover](../tasks/00038-TASK.md) and the matching Access Control
work is coordinated per TASK. Each hold needs a compatible package revision, matching evidence or a named gap,
and Slim-owner agreement on the local scope. Do not wait for an entire upstream TICKET or serially block the
four slices on one another. Role assignment also uses TASK-00022's Roles read contract. Slim owns its HTTP,
React and PostgreSQL parity checks. This TICKET does not authorize implementation.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00024 — Browse the Users directory](../tasks/00024-TASK.md) | [TICKET-00018](00018-TICKET.md) | done | [TASK-00019](../tasks/00019-TASK.md), [TASK-00032](../tasks/00032-TASK.md) | — | live |
| — | [TASK-00025 — Invite users and recover pending invitations](../tasks/00025-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| — | [TASK-00026 — Enable, disable, and restore users](../tasks/00026-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
| — | [TASK-00027 — Assign and remove user roles](../tasks/00027-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md), [TASK-00022](../tasks/00022-TASK.md) | — | live |
| — | [TASK-00028 — Revoke another user's session with audit](../tasks/00028-TASK.md) | [TICKET-00018](00018-TICKET.md) | needs-info | [TASK-00024](../tasks/00024-TASK.md) | — | live |
<!-- planning:children:end -->

## Progress

The [read-only Users directory](../tasks/00024-TASK.md) passed independent Review and QA and satisfies AC-02.
Invitation recovery, lifecycle changes, role assignment and other-user session administration remain open on
the holds in their TASKs; no accepted behavior or requirements are removed.
