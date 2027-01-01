---
id: TICKET-00016
epic: EPIC-00004
title: Activate and use a local account
status: done
order:
blocked_by: TICKET-00012
---

# Activate and use a local account

## Problem and Outcome

A developer can set up an isolated Slim starter and activate its first administrator. A person can sign in, recover
access and manage their own sessions through the released shared frontend, backed by real Slim persistence.

## Included Use Cases

- Set up checkout-owned HTTPS, independent secrets, a migrated local database and captured mail using Slim's
  tools. Invite the first administrator through the trusted CLI and complete activation with a synthetic address.
- Sign in, read a safe current principal, restore or refresh a session, and sign out. Request and complete a
  password reset, change the signed-in account's password, list own sessions and revoke another owned session.
- Install public npm `@fight-systems/react-foundation@0.1.0` exactly in the lock and compose its public account,
  controls and CSS exports. Build the Slim-owned shell in `client/`, with Project Slim branding, accessible
  navigation and a useful landing page that follows the Symfony visual reference in the EPIC.
- Use released Common/AccessControl contracts and the Agent OS Slim conventions identified in
  [EPIC-00004](../../epics/archive/00004-EPIC.md). Commands change credentials or session state; principal, allowed form
  metadata and session reads return safe no-store data. Use canonical package outcomes and events as applicable;
  credential mail is a local post-commit effect, not proof of delivery. No new public event feed.

## Exclusions

Ongoing user administration, administration of other users' sessions, Roles and Permissions management, public
registration, active-account email change, external mail, shared ingress, and the broader Wayfinder rollout.

## Dependencies and Sequencing

Final acceptance reuses the starter's safe-error correction under [TICKET-00012](00012-TICKET.md) and
[TASK-00010](../../tasks/archive/00010-TASK.md); do not duplicate that repair. Qualify the actual public Composer signatures and
lock for this integration. This ticket establishes the authenticated host for the other EPIC requirements. Build the shell in
[TASK-00029](../../tasks/archive/00029-TASK.md) before integrating activation and sign-in in [TASK-00019](../../tasks/archive/00019-TASK.md).
Shell acceptance alone does not establish authenticated behavior.

## Acceptance Criteria

- [ ] **AC-01:** Reproducible setup over real isolated HTTPS uses persisted synthetic data and captured mail. First
  admin is invitation-led and CLI-only. Verify activation and reset mail without exposing credentials in logs.
- [ ] **AC-02:** The exact published package builds from its locked public exports. Slim owns the host shell and
  proves keyboard/focus, narrow and wide layouts, and light and dark themes. Preserve unrelated routes and data.
- [ ] **AC-03:** The real Slim `/api/v1` pipeline follows the EPIC's Agent OS configuration and middleware order.
  Source-backed descriptions reflect the used wire contract, including safe failures and allowlisted form metadata.
- [ ] **AC-04:** Browser and HTTP checks prove restoration and rotation, expiry, logout, revocation and password
  changes, with memory-only access credentials and Secure, HttpOnly refresh cookies. Missing or invalid required
  CSRF/Origin checks, wrong-owner requests and attempts to revoke the current session through the other-session
  action are rejected without mutation. Verify safe errors and no sensitive diagnostics.

## Verification

Use focused Slim PHP and browser checks against the actual local stack, the Slim Unit-only coverage standard,
`./bin/build`, and independent Review and QA. Record the exact npm and Composer identities, setup steps,
compatibility findings, and unverified production limits. Another host's result is not Slim evidence.

## Implementation Handoff

The maintainer approved the TASK slices in the projection below, including the shell prerequisite. When a local
TASK is ready and Build is invoked, use a registered isolated worktree. This TICKET does not authorize implementation.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00019 — Activate the first administrator and sign in](../../tasks/archive/00019-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00010](../../tasks/archive/00010-TASK.md), [TASK-00029](../../tasks/archive/00029-TASK.md) | — | archived |
| — | [TASK-00020 — Reset and change a password](../../tasks/archive/00020-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00019](../../tasks/archive/00019-TASK.md) | — | archived |
| — | [TASK-00021 — Review and revoke your own sessions](../../tasks/archive/00021-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | [TASK-00019](../../tasks/archive/00019-TASK.md) | — | archived |
| — | [TASK-00029 — Build the branded Project Slim application shell](../../tasks/archive/00029-TASK.md) | [TICKET-00016](00016-TICKET.md) | done | — | — | archived |
<!-- planning:children:end -->

## Progress

[TASK-00029](../../tasks/archive/00029-TASK.md) delivered the independently accepted public shell portion of AC-02.
[TASK-00019](../../tasks/archive/00019-TASK.md) passed independent Review and QA for first-admin activation, sign-in,
and baseline session restoration, rotation and sign-out. [TASK-00020](../../tasks/archive/00020-TASK.md) passed independent
Review and QA for local password recovery, signed-in password change and the resulting session retirement.
[TASK-00021](../../tasks/archive/00021-TASK.md) passed independent Review and QA for listing and revoking another owned
session, including denial without mutation and rejection of revoked access.
