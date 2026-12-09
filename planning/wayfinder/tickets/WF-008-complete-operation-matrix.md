# Complete Operation Matrix

**Labels:** `wayfinder:research`
**Mode:** AFK
**Status:** Closed
**Gate:** Met for research: approved Symfony matrix and matching released package revisions
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-001, WF-003, WF-004, WF-005, WF-006, WF-007

## Question

What complete operation matrix accounts for every released AccessControl capability and every required product journey
without forcing composition-only or operator capabilities into HTTP?

## Must decide

- Reconcile the WF-001 capability inventory with the persistence, security, authorization, worker, scheduler, and
  realtime contracts.
- Enumerate all user, agent, administrator, recovery, invitation, credential, session, role, permission, policy, and
  audit journeys supported by the released packages.
- For each HTTP operation, define method, path, inputs, typed JSend output, errors, permission, authentication,
  audit effect, idempotency or concurrency behavior, pagination, and stable OpenAPI operation ID.
- For each non-HTTP capability, deliberately classify its CLI, worker/subscriber, scheduled, or composition-only
  boundary and document how it is verified.
- Identify realtime notifications and authoritative refetch behavior associated with each mutating journey.
- Prove bidirectional completeness: every released capability is classified and every exposed operation maps to a
  released capability or an explicitly consumer-owned composition concern.
- Map every exposed row to a Slim Action/Responder pair, Fight Common CQRS dispatch, package command/query or
  synchronous security service, transaction owner, audit effect, and post-commit side effects.
- Record denied, unauthenticated, invalid, missing, conflicting, expired, revoked, replayed, throttled, and concurrent
  outcomes wherever they can occur.

## Resolution boundary

This ticket owns the complete delivery and operation catalog. It does not implement endpoints, adapters, commands,
workers, or UI and must not expose classes merely to make the matrix appear complete. The named implementation
owners reconcile concrete Slim wiring and runtime parity against the approved matrix.

## Resolution

The maintainer approved Symfony's account matrix as the primary reference and Agent OS as a behavior
cross-check. Both starters lock the same released AccessControl and Common revisions. The
[Slim operation crosswalk](../research/wf-008-slim-operation-matrix.md) matches 12 registered Slim routes to their
local Actions and targets, assigns the other 24 candidate routes to the existing human-account TASKs, and links
the released-command and query inventory for non-HTTP dispositions. Preserve the actual Slim wire contract;
exclude Agent OS product routes and all unapproved operations.

The maintainer approved the Symfony methods and paths for the 24 candidate account routes. Preserve Slim's 12
registered methods and paths. Use the Slim crosswalk and the wire rules below together. This is a planning
decision, not proof that the candidate routes or their contracts work in Slim.

### Approved policy: Mercure subscriber-token delivery

The maintainer approved carrying a separately signed subscriber token in the access JWT's `rtt` claim at issuance and
refresh, as Symfony does. Omit it when no topic is allowed. No token endpoint, top-level response field or token
in `/me`. The browser keeps it in memory and sends only the inner token to the same-origin stream in the
Authorization header, never the outer API JWT or a URL credential. Replace the stream on successful refresh;
close it on sign-out or loss of the grant. Keep the WF-007 expiry and access checks in force.

### Approved operation IDs, wire descriptions and Swagger

- Preserve published Slim operation IDs and wire behavior. Where Slim has no published ID, use the approved
  reference row's `account_`-prefixed ID as the stable explicit ID. Do not derive it from a PHP class or route name.
- For candidate routes, use the [reference wire descriptions](https://github.com/johnnickell/project-symfony/blob/64c71acd92e8f4019194e057ac0da097684f48f2/scripts/account-openapi-contract.php)
  where consistent with the owning Slim TASK and WF decisions. Record any difference in the owning Slim contract
  and tests, including actual safe error outcomes and transaction behavior. A reference row is not Slim runtime proof.
- Keep Swagger read-only under ADR 0002, with no live-request allowlist. The viewer and document still require
  the allowed environment, sign-in and current documentation permission. No change to API admission.

This closes the planning decision. Concrete Slim wiring and runtime parity checks remain with the named
implementation owners; no implementation starts as part of this closeout.
