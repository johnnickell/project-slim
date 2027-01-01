# Principal and Authorization Mapping

**Labels:** `wayfinder:grilling`
**Mode:** HITL
**Status:** Closed
**Gate:** —
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-004, WF-005

## Question

How should Slim map distinct User and Agent principals to roles, permissions, managed policy, authorization
enforcement, cache behavior, and audit evidence?

## Must decide

- Preserve User and Agent as distinct principal kinds with explicit identity, authentication, lifecycle, and display
  boundaries.
- Define the canonical role and permission catalog and which entries are application-managed versus authored.
- Define assignment, removal, listing, effective-permission, and managed-policy reconciliation behavior.
- Locate authorization checks across middleware, Actions, application dispatch, CLI, workers, subscribers, and
  composition-only services so no alternate delivery path bypasses policy.
- Define authorization-cache keys, safe invalidation triggers, stale-read tolerance, and authoritative fallbacks.
- Define audit subjects, actors, targets, decisions, reasons, and correlation data without leaking secrets.

## Resolution boundary

This ticket settles the principal and authorization model across delivery boundaries. It does not invent package
capabilities, finalize HTTP paths, implement policy adapters, or conflate machine Agents with human Users.
WF-008 owns the exact operation-to-permission inventory.

## Resolution

The maintainer approved this contract. WF-004 and WF-005 are closed. The [approved human-account EPIC](../../../epics/archive/00004-EPIC.md#exclusions)
excludes Agent/HMAC provisioning from its slice. WF-004 leaves exact managed grants and any changes to existing
administrator authority to this decision; general seeding remains deferred until after the MVP.

### Approved MVP scope: human Users only

The maintainer excluded Agent enrollment and sign-in from the MVP. Do not issue machine credentials or let an Agent
sign in as a User. When a later slice admits Agents, give them their own identities, credentials, lifecycle and explicitly assigned
permissions. Do not treat internal worker or system identities as enrolled Agents or grant future Agent-only
permissions to human Roles by default. The scope decision comes before defining which permissions human
administrators receive; it does not change any existing grant.

### Approved policy: managed Super Admin grants

The maintainer approved explicit grants for every approved MVP human-admin permission in `ROLE_SUPER_ADMIN`. Do not use a
wildcard, infer authority from the role name, or grant new permissions automatically when they are added to the
catalog. Preserve current grants until an approved transition specifies exactly what changes; do not change grants
through schema migration or edit unrelated custom Roles. This follows the working direction in
[WF-004](WF-004-doctrine-persistence-and-bootstrap-contract.md#resolution) without adopting a general seeding tool.

### Approved direction: application-owned permission fixtures

Applications created from the Slim template will own their managed permissions and role grants in fixture files.
A future seeder will persist managed permission definitions and reconcile explicit grants on managed roles, adding
or removing grants to match those files. Adding a permission definition alone must not grant it. Custom roles
and permissions remain UI-managed and outside the seeder's authority. Removing a managed grant is not approval
to delete permission definitions, change User assignments, or overwrite custom records.

Design the seeder and existing-install transition later. This decision does not select a file format, execution
trigger or rollout process, or add custom permission editing to the MVP. Preserve existing grants until an
approved transition; schema migrations do not alter authority.

### Approved policy: live permission decisions

The maintainer approved live persisted authority for each protected request. Resolve it once within the request
where appropriate, but do not reuse a permission decision across requests. The browser can cache roles and
permissions for display; the server never trusts that cache to authorize an operation. Preserve separate
actor, target and state checks at each exposed HTTP, CLI or worker entry. Revisit shared caching only if a
measured need warrants an explicit invalidation policy.

### Approved entry checks, catalog ownership and audit

- **Entry checks.** Each exposed entry point establishes a trusted actor and admits the exact operation with
  current authority. HTTP Actions use the matched operation's named permissions; CLI commands admit the operator
  explicitly; workers and subscribers use only the system capabilities assigned to their job. No UI, raw bus or
  alternate transport grants authority. The use case or package retains its ownership, target, tier and state
  guards, including checks that must hold at write time. Deny when authority cannot be established.
- **Catalog.** Preserve the named permissions already contracted by Slim, such as `READ_ROLES`, `READ_PERMISSIONS`
  and `READ_USERS`. Use the [approved human-account scope](../../../epics/archive/00004-EPIC.md#requirements) for catalog and
  assignment changes: protect managed roles, separate reads from writes and qualify allowed targets. WF-008 owns
  the exact operation-to-permission inventory; do not add a catch-all permission or grant speculative entries.
- **Audit.** Require durable audit for role assignments and removals, permission grant changes and managed-policy
  changes when that seeder is delivered. Record the actor, action, affected subject and changed grant, with safe
  correlation and restricted reasons where the operation requires them. Commit required audit with the change under
  WF-004. Denials may produce redacted diagnostics, but never a success record. Retain WF-005's account audit.

This closes the planning decision. The operation-to-permission inventory remains with WF-008, and the fixture
mechanism and the transition for existing installs remain deferred. No grants change as part of this decision.
