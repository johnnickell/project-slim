# Doctrine Persistence and Bootstrap Contract

**Labels:** `wayfinder:prototype`
**Mode:** HITL
**Status:** Closed
**Gate:** —
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-001, WF-003

## Question

How should Slim implement durable AccessControl ports with Doctrine while preserving transactional integrity,
portable verification, managed policy, and a safe first-administrator bootstrap?

## Must decide

- Define mapping ownership for package domain objects without modifying or copying package source.
- Map repository ports to Doctrine adapters and settle identity, timestamp, uniqueness, locking, and pagination
  behavior.
- Define migration ownership, generation, review, execution, rollback expectations, and schema validation.
- Settle transaction boundaries so state changes and audit records are atomic, including failure behavior.
- Define meaningful PostgreSQL verification for migrations, mapping, locking, uniqueness, and concurrency.
- Define convergent managed-policy reconciliation that preserves unrelated authored records and fails safely on
  collisions.
- Define an invitation-led administrator bootstrap with repeatability, secret handling, and operator evidence.

## Resolution boundary

This ticket settles persistence and bootstrap contracts and may use disposable prototypes. It does not implement the
production adapters or migrations, select endpoint shapes, permit destructive reconciliation, or introduce public
self-registration. Exact mappings and mechanics belong to the work that adopts this contract.

## Resolution

The maintainer approved the contract below using Fight Agent OS's tested PostgreSQL approach as the reference.
No additional prototype or planning gate is required. PostgreSQL supersedes the earlier MySQL-only direction.
[TASK-00031](../../../tasks/archive/00031-TASK.md) delivered the shipped account migration; the implementation that adopts
Doctrine migration history and the command-bus bootstrap owns verification against Slim's schema and grants.

The [PostgreSQL and bootstrap comparison](../research/wf-004-postgresql-bootstrap-reference-research.md) shows that
both projects use Doctrine DBAL with application-owned SQL adapters. Agent OS supplies reference patterns for
explicit migrations, isolated PostgreSQL verification, transactional audit and managed-policy preview/apply.
Use those patterns by default where they fit; do not copy its installation catalog or table layout. Bring only
Slim-specific tradeoffs to the maintainer.

First-admin setup must go through the registered command bus. CLI and HTTP entry points dispatch commands; they
must not call repositories or handlers directly. Do not route around package commands with repository writes,
wrap their handlers in an outer transaction, or rewrite package handlers in Slim.

Match Agent OS's manual bootstrap, normally once per installation and one trusted operator at a time. Require
explicit confirmation. Refuse if a Super Admin already exists or the check cannot establish that none exists.
Dispatch managed-policy reconciliation, `InvitePendingUser` and `AssignRoleToUser` through the registered bus.
Keep their separate transactions. The pending User activates by private invitation; delivery may begin after the
invitation commits, before assignment. Verify the committed invitation, assignment and completion evidence before
reporting success. Redact output and report partial or uncertain results without implying rollback.

The maintainer explicitly superseded the earlier all-or-nothing requirement. No upstream atomic command, bootstrap
lock, automatic retry, compensation or reset is needed. An operator can explicitly reset a disposable fresh
installation database and start over. Bootstrap itself never deletes data or resets a database.

Follow Agent OS for explicit, versioned Doctrine migrations and isolated PostgreSQL verification. The shipped
Slim schema has a version marker but no Doctrine migration history. For an existing database, verify the expected
baseline before recording it as applied; do not rerun schema creation or stamp an unknown schema. Handle an
empty database through normal migration. Preserve existing identities, sessions, grants and authority on upgrade,
as [TASK-00031](../../../tasks/archive/00031-TASK.md) requires. Prove the baseline adoption in the owning migration work;
no separate planning or implementation TASK is needed for that proof.

Schema migration itself must not grant or revoke authority. Defer the general managed Role and Permission seeding
process until after the MVP. It is not a prerequisite for the current approved TASKs. When resumed, use Agent OS's
preview/apply pattern as a reference and leave custom Roles untouched. Do not assume a file format, User seeding,
or automatic privilege expansion.

The maintainer's working direction, not an approved catalog rule: Project Slim likely lists every current managed
Permission for `ROLE_SUPER_ADMIN` while there are no Agent-only Permissions. Grant membership explicitly; do not
add a wildcard or runtime rule that automatically grants new Permissions. This is specific to Slim, not a rule for
other applications. [WF-006](WF-006-principal-and-authorization-mapping.md) owns the exact catalog, existing-admin
transition and Agent-only separation. JSON or YAML for project-specific Users, Roles and Permissions is an idea
to revisit once the seeding process is defined.

## Approved contract

- **Repositories.** Use Slim-owned SQL and Doctrine DBAL adapters for the required released repository ports. Map
  through public package contracts; no AccessControl ORM mappings, copied package code, or parallel store. Preserve
  typed IDs and canonical keys. Store timestamps as UTC instants at the precision the public types require. Enforce
  identity and canonical-key uniqueness in PostgreSQL. Use bounded locking or conditional writes for contested state;
  distinguish conflicts from storage failures. Order paged reads by a stable key plus unique ID; WF-008 owns the
  public pagination contract.
- **Migrations.** Slim owns versioned Doctrine migrations, applied explicitly, never on startup. Generate drafts
  where useful; review the SQL for locks and data effects. Before recording an existing baseline, check tables,
  columns, constraints, indexes and relevant functions and triggers; the version marker alone is insufficient.
  Validate fresh and upgraded schemas. Failed transactional migrations must leave schema and history unchanged.
  After a committed migration, use a tested rollback where safe; otherwise document restore or forward repair.
  No migration path silently changes grants.
- **Writes and audit.** Each package command keeps its transaction boundary. State and any required durable audit
  share one connection and transaction; failure of either rolls back both. Admission writes that must survive a
  rejection remain independent. External effects follow the commit that records their durable intent. An uncertain
  commit calls for inspection, not replay.
- **Policy.** Defer general seeding. Later, preview changes to explicitly managed policy and recompute them inside
  the write transaction. An identical rerun is a no-op. Abort on collisions with authored or ambiguous records;
  do not adopt, delete or rewrite unrelated records. WF-006 owns exact grants and any transition for existing admins.
- **Evidence.** Reuse TASK-00031 for the behavior it proved. In the owning implementation, use isolated PostgreSQL
  with synthetic data to prove fresh migration, baseline adoption and drift refusal, unchanged upgrade authority,
  and atomic state/audit rollback. Use two connections to prove competing writes, bounded waits and uniqueness
  where those guarantees are new. Verify bootstrap progress without exposing credentials, links or addresses.

### Bootstrap failure walkthrough

[The previous setup](https://github.com/johnnickell/project-slim/blob/fc22dacfd686710e7ec35adaed377beb5fb33eab/src/Application/Account/InviteFirstAdmin.php) commits its claim, grant and assignment
together; [schema preparation](../../../../src/Adapter/Persistence/Account/AccountDatabase.php) installs a trigger for
later first-admin session grants. Neither proves the split flow. Preserve existing grants on upgrade and verify
that the old claim path cannot implicitly change authority in the replacement flow.

| Observed state | Expected operator result |
| --- | --- |
| Super Admin exists, or absence cannot be established | Refuse before dispatching writes. |
| Invitation commits; assignment fails or is uncertain | Report partial or unknown. The invite may already have gone out; activation alone does not establish administrator authority. Inspect durable state; do not rerun automatically. |
| Assignment commits; completion evidence is missing | Report incomplete or unknown. Refuse a second bootstrap if the Super Admin exists; retain committed writes. |
| Invitation, assignment and completion evidence are confirmed | Report success without exposing the invite or claiming unverified delivery. |

This walkthrough records expected behavior. Closing the decision does not authorize implementation.
