---
id: TICKET-00017
epic: EPIC-00004
title: Manage Roles and inspect Permissions
status: done
order:
blocked_by: TICKET-00016
---

# Manage Roles and inspect Permissions

## Problem and Outcome

An authorized administrator can inspect the access catalog and maintain eligible custom Roles through the shared
frontend. The server remains authoritative for the catalog, permission boundaries and committed changes.

## Included Use Cases

- Read Roles and read-only Permissions using safe list and detail Views. Inspect Role membership when admitted to
  both catalogs. Reuse the Roles catalog read contract for the Users role picker.
- Create, rename and remove eligible custom Roles; grant or revoke an eligible Permission. Use canonical package
  commands, queries and established events. Confirm where required, refetch committed state, and reconfirm stale
  intent rather than replaying it. Do not introduce a new transport for events.
- Restore page, page size and sort for each catalog through the host URL. Validate input server-side, sort the full
  authorized dataset with stable ties, and page with a matching total. Neither table searches or filters.

## Exclusions

Permission-definition writes, a managed-role editor, User role assignments, search, filters and realtime.

## Dependencies and Sequencing

Final acceptance uses the authenticated Slim host from [TICKET-00016](00016-TICKET.md). Make the Roles read contract
available to [TICKET-00018](00018-TICKET.md) without making its role picker depend on custom-role editing. This is a
shared read dependency, not a prerequisite for unrelated invitation or user work.

## Acceptance Criteria

- [x] **AC-01:** Real Slim HTTP and browser checks prove separate read and write admission, permitted custom Role
  effects, eligible grants/revocations, and read-only Permissions. Denied targets, managed Roles, ineligible grants
  and stale edits cannot mutate state; the client refetches and asks for fresh confirmation where needed.
- [x] **AC-02:** Roles and Permissions page the same authorized datasets used for totals. Only Name, ID and Created
  sorts are accepted, with stable ties. Cover empty and changed totals and out-of-range pages. Search and filter
  URL input never enables either behavior.
- [x] **AC-03:** Copied URLs, reload and Back/Forward restore supported table state without loops or stale rows,
  preserve unrelated host options, and discard rows when authority is no longer current. Verify keyboard access.

## Verification

Use focused Slim HTTP, persistence and real browser checks with synthetic data, the Slim Unit-only coverage
standard, `./bin/build`, and independent Review and QA. Check actual API status, payload and state, not just hidden
controls. Document the source-backed route contract and reuse unchanged frontend package evidence only where it applies.

## Implementation Handoff

The maintainer approved separate catalog-read and custom-role TASKs. The Users role picker needs
[TASK-00022](../../tasks/archive/00022-TASK.md)'s Roles read contract, not [TASK-00023](../../tasks/archive/00023-TASK.md)'s editing workflow.
The pinned `RolesPage` required a mutation service, so TASK-00023 mounted it with the editing workflow rather than
creating a temporary read-only page. When a local TASK is ready and Build is invoked, use a registered isolated
worktree. This TICKET does not authorize implementation.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00022 — Publish authorized catalog reads and the Permissions page](../../tasks/archive/00022-TASK.md) | [TICKET-00017](00017-TICKET.md) | done | [TASK-00019](../../tasks/archive/00019-TASK.md) | — | archived |
| — | [TASK-00023 — Manage custom Roles and their Permissions](../../tasks/archive/00023-TASK.md) | [TICKET-00017](00017-TICKET.md) | done | [TASK-00022](../../tasks/archive/00022-TASK.md) | — | archived |
<!-- planning:children:end -->

## Progress

[TASK-00022](../../tasks/archive/00022-TASK.md#independent-acceptance-and-delivery-checkpoint) passed independent Review and QA
for catalog reads and the read-only Permissions page. The Roles read contract is ready for the Users role picker.
[TASK-00023](../../tasks/archive/00023-TASK.md#independent-acceptance-and-delivery-checkpoint) passed independent Review and QA
for the Roles page, custom Role and Permission writes, and recovery from stale intent. Both child TASKs are done.
