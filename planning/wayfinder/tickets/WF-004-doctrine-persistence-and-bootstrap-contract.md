# Doctrine Persistence and Bootstrap Contract

**Labels:** `wayfinder:prototype`
**Mode:** HITL
**Status:** Open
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
self-registration. Exact mappings and mechanics remain fog until closure.

## Resolution

Open. The maintainer selected PostgreSQL for Slim, using Fight Agent OS as the reference. This supersedes the earlier
MySQL-only direction. [TASK-00031](../../tasks/00031-TASK.md) owns migration of the shipped account slice; the broader
mapping, policy, audit and bootstrap decisions above remain open.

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
as [TASK-00031](../../tasks/00031-TASK.md) requires. Prove the baseline adoption in the owning migration work;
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
