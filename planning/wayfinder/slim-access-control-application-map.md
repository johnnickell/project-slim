# Wayfinder Map: Slim AccessControl Application

**Label:** `wayfinder:map`
**Status:** Active

> This map is an **index, not a store**. Each material decision lives in exactly one linked ticket under
> `tickets/`; this map only summarizes the linked resolutions and shows the next decision frontier.

## Destination

An implementation-ready plan for a complete Slim starter that composes the released Fight Common and Fight
AccessControl packages into a local Docker application, covers every consumer-relevant AccessControl journey,
generates its own authoritative OpenAPI document from shared package schemas plus Slim-owned operations, delivers
private realtime updates through Mercure, and owns an
editable React SPA in `client/`, with build/output integration qualified from the completed source client.

**Done** = WF-001 through WF-010 are closed; every released package capability has an intentional HTTP, CLI,
worker, or composition-only delivery boundary; the completed reusable source client has been verified; remaining fog is
resolved or explicitly excluded; and WF-010 links the resulting EPIC, requirement TICKETs, and independently verifiable
implementation TASKs.

## Notes

- This charting slice changes no runtime behavior, public API, schema, environment contract, container, or generated
  client.
- Slim owns composition, routes, middleware, Actions, Responders, HTTP, persistence and integration adapters,
  presentation, local runtime, and the independently maintained SPA. Fight Common and Fight AccessControl remain
  public Composer dependencies; package source and unpublished internals must not be copied.
- The target architecture preserves `Domain <- Application <- Adapter`. A complete consumer boundary does not mean
  exposing every public PHP class over HTTP.
- `/api/v1/access`, typed JSend responses, asymmetric access JWTs with rotating refresh sessions, Mercure, and an
  editable React client are target assumptions to validate in the owning tickets, not contracts established by this
  map.
- Docker evidence qualifies local development only. Production deployment and production-readiness certification
  require separate authority.
- Private reference material may inform generic requirements only. Public planning artifacts must not contain
  private identities, paths, hashes, package internals, or derivation claims.
- [WF-001](tickets/WF-001-released-package-contract-audit.md) now uses the TASK-00006 released Common v1.4.0 /
  AccessControl v0.8.0 baseline; its complete capability inventory remains open. Qualify installed component schemas
  and the reusable source wire contract rather than infer compatibility from package or route names.
- The maintainer's 2026-10-24 direction selects Agent OS's reusable non-domain foundation and, once complete, its
  frontend/login flow and tests. This supersedes the earlier Symfony comparison gates; each decision still owns
  qualification of its exact source behavior. No source-domain features or unfinished authentication are adopted.
- Slim generates exactly one OpenAPI 3.1 artifact in one pass from installed package resources and Slim-owned
  Actions, DTOs, routes, security declarations, and project components; it never merges separate specs.

## Decisions so far

1. **[Released Package Contract Audit](tickets/WF-001-released-package-contract-audit.md) is open.** It will establish the released public capability inventory and intentional delivery classification.
2. **[Local Development Runtime Contract](tickets/WF-002-local-development-runtime-contract.md) is open and paused.** Partial runtime/HTTPS/Mercure direction is recorded there; shared-resource ownership, worktree test isolation, and ingress integration await Fight Agent OS direction.
3. **[Slim ADR and OpenAPI Contract](tickets/WF-003-slim-adr-and-openapi-contract.md) is open.** It will settle the Slim HTTP architecture, response language, error boundary, versioned path, and OpenAPI authority.
4. **[Doctrine Persistence and Bootstrap Contract](tickets/WF-004-doctrine-persistence-and-bootstrap-contract.md) is open.** It will settle durable adapters, atomicity, reconciliation, and first-administrator bootstrap.
5. **[Authentication and Account Security Contract](tickets/WF-005-authentication-and-account-security-contract.md) is open.** It will settle browser-safe authentication, credentials, throttling, restoration, logout, and revocation.
6. **[Principal and Authorization Mapping](tickets/WF-006-principal-and-authorization-mapping.md) is open.** It will settle User and Agent principals, managed authorization data, enforcement, invalidation, and audit boundaries.
7. **[Workers, Scheduling, and Mercure Contract](tickets/WF-007-workers-scheduling-and-mercure-contract.md) is open.** It will settle asynchronous, scheduled, and private realtime delivery behavior.
8. **[Complete Operation Matrix](tickets/WF-008-complete-operation-matrix.md) is open.** It will account for every released capability and product journey across all delivery boundaries.
9. **[React SPA Adoption and Slim Adaptation](tickets/WF-009-react-spa-adoption-and-slim-adaptation.md) is open.** It will settle one-time client adoption, independent ownership, build output, browser lifecycle, realtime, and human journeys.
10. **[Implementation Handoff Acceptance Contract](tickets/WF-010-implementation-handoff-acceptance-contract.md) is open.** It will synthesize closed decisions into the canonical implementation-planning hierarchy.

## Tickets

| Ticket | Type | Mode | Status | Depends On | Gate |
|---|---|---|---|---|---|
| [WF-001 — Released Package Contract Audit](tickets/WF-001-released-package-contract-audit.md) | Research | AFK | **Open** | — | Released baseline installed; full capability inventory pending |
| [WF-002 — Local Development Runtime Contract](tickets/WF-002-local-development-runtime-contract.md) | Grilling | HITL | **Open** | — | Fight Agent OS shared-resource, test-isolation, and ingress direction |
| [WF-003 — Slim ADR and OpenAPI Contract](tickets/WF-003-slim-adr-and-openapi-contract.md) | Prototype | HITL | **Open** | WF-001, WF-002 | Qualified reusable Agent OS wire contract |
| [WF-004 — Doctrine Persistence and Bootstrap Contract](tickets/WF-004-doctrine-persistence-and-bootstrap-contract.md) | Prototype | HITL | **Open** | WF-001, WF-003 | — |
| [WF-005 — Authentication and Account Security Contract](tickets/WF-005-authentication-and-account-security-contract.md) | Grilling | HITL | **Open** | WF-003, WF-004 | Completed Agent OS authentication contract |
| [WF-006 — Principal and Authorization Mapping](tickets/WF-006-principal-and-authorization-mapping.md) | Grilling | HITL | **Open** | WF-004, WF-005 | — |
| [WF-007 — Workers, Scheduling, and Mercure Contract](tickets/WF-007-workers-scheduling-and-mercure-contract.md) | Prototype | HITL | **Open** | WF-002, WF-005, WF-006 | Qualified reusable Agent OS realtime contract |
| [WF-008 — Complete Operation Matrix](tickets/WF-008-complete-operation-matrix.md) | Research | AFK | **Open** | WF-001, WF-003 through WF-007 | Qualified reusable source operation inventory |
| [WF-009 — React SPA Adoption and Slim Adaptation](tickets/WF-009-react-spa-adoption-and-slim-adaptation.md) | Prototype | HITL | **Open** | WF-005, WF-008 | Completed and accepted Agent OS frontend/authentication reference |
| [WF-010 — Implementation Handoff Acceptance Contract](tickets/WF-010-implementation-handoff-acceptance-contract.md) | Grilling | HITL | **Open** | WF-001 through WF-009 | Human approval of the handoff |

## Blocking relationships

```text
Released Common + AccessControl capability inventory ──→ WF-001 ──┬──→ WF-003 ──→ WF-004 ──→ WF-005 ──→ WF-006 ──→ WF-007 ──┐
                                             │         │           │                    │              │
WF-002 ──────────────────────────────────────┘         └───────────┴────────────────────┴──→ WF-008 ──┤
WF-005 ─────────────────────────────────────────────────────────────────────────────────────→ WF-009 ──┤
WF-008 ─────────────────────────────────────────────────────────────────────────────────────→ WF-009 ──┤
Qualified source wire/realtime/operation/client gates ───────────────────────────────────────────────→ WF-003/WF-007/WF-008/WF-009
WF-001 through WF-009 ──────────────────────────────────────────────────────────────────────→ WF-010
```

## Frontier

[WF-002 — Local Development Runtime Contract](tickets/WF-002-local-development-runtime-contract.md) remains the
one authored frontier, but its interview is paused pending Fight Agent OS direction on shared resources,
worktree test isolation, and ingress integration. No available next decision is selected while this gate remains.

## Not yet specified (fog)

- WF-001 owns the exact released capability inventory and whether each capability is HTTP, CLI, worker, or
  composition-only.
- WF-002 owns the remaining full-topology image/service versions, ports, health probes, mounts, worker/scheduler
  topology, wrapper semantics and environment contract. Its linked TASK-00007 boundary covers only today's stateless
  development service and checkout isolation. Shared-resource ownership and database/test-data isolation still await
  Fight Agent OS direction; full per-worktree infrastructure duplication is not assumed.
- WF-003 owns Action and Responder namespaces and signatures, CQRS dispatch seams, validation mechanics, JSend and
  error schemas, the exact `/api/v1/access` route shape, operation naming, and one-pass OpenAPI generation/drift.
- WF-004 owns Doctrine mappings, repository mechanics, migration topology, transaction and audit atomicity,
  PostgreSQL verification, managed-policy reconciliation, and administrator bootstrap details. The shipped account
  migration is scoped separately in [TASK-00031](../tasks/00031-TASK.md).
- WF-005 owns JWT algorithms and claims, key rotation, access and refresh lifetimes, cookie attributes, CSRF and
  origin policy, throttling values, credential rules, startup restoration, logout, and revocation semantics.
- WF-006 owns the exact User and Agent principal model, role and permission catalog, managed-policy ownership,
  enforcement points, cache keys and invalidation, and authorization audit events.
- WF-007 owns transports, queue names, retry and failure policy, scheduled command cadence, subscriber topology,
  Mercure topic schemas and authorization, reconnect behavior, and authoritative refetch triggers.
- WF-008 owns methods, paths, request and response schemas, permissions, audit effects, idempotency and concurrency,
  pagination, OpenAPI operation IDs, and deliberate non-HTTP classifications for every operation.
- WF-009 owns the verified source-client inventory, one-time adoption boundary, independently owned component and
  route inventory, source build/style configuration, generated-type workflow, authentication lifecycle, accessibility,
  realtime UX, fallback behavior, and human journey evidence.
- WF-010 owns EPIC and requirement TICKET boundaries, vertical implementation TASK size and ordering, acceptance evidence, and
  the final definition of implementation readiness.

## Out of scope

- Production deployment, infrastructure provisioning, DNS, release qualification, package publication, tags, or
  production-readiness certification.
- Public self-registration unless separately authorized by a future local contract.
- Copying Fight Common or Fight AccessControl internals into Slim.
- A shared runtime frontend package or any coupling that prevents `client/` from being independently edited.
- Implementing containers, routes, schemas, persistence, authentication, workers, realtime, or client behavior while
  this map is being charted.
