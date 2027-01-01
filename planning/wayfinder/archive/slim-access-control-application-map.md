# Wayfinder Map: Slim AccessControl Application

**Label:** `wayfinder:map`
**Status:** Closed

> This map is an **index, not a store**. Each material decision lives in exactly one linked ticket under
> `tickets/`; this map only summarizes the linked resolutions and shows the next decision frontier.

## Destination

An implementation-ready plan for a complete Slim starter that composes the released Fight Common and Fight
AccessControl packages into a local Docker application, covers every consumer-relevant AccessControl journey,
generates its own authoritative OpenAPI document from shared package schemas plus Slim-owned operations, delivers
private realtime updates through Mercure, and owns an editable React SPA in `client/` that consumes public account
components and controls from the released shared React package.

**Done** = WF-001 through WF-010 are closed; every released package capability has an intentional HTTP, CLI,
worker, or composition-only delivery boundary; remaining client work has a named owner and verification requirements; remaining fog is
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
- WF-003 retains the shipped `/api/v1` base. WF-005 owns access JWTs and rotating refresh sessions. Typed JSend
  responses, Mercure, and an editable React client remain subject to the owning decisions.
- Docker evidence qualifies local development only. Production deployment and production-readiness certification
  require separate authority.
- Private reference material may inform generic requirements only. Public planning artifacts must not contain
  private identities, paths, hashes, package internals, or derivation claims.
- [WF-001](tickets/WF-001-released-package-contract-audit.md) inventories released Common v1.5.1 and AccessControl
  v0.11.0. The older TASK-00006 baseline is historical. Still qualify actual component schemas and the reusable
  source wire contract rather than infer compatibility from package or route names.
- Adopt reusable non-domain behavior from the references named in each decision, not application source. WF-009
  extends the published React package boundary beyond the shipped account slice; Slim still owns its host and build.
- Slim generates exactly one OpenAPI 3.1 artifact in one pass from installed package resources and Slim-owned
  Actions, DTOs, routes, security declarations, and project components; it never merges separate specs.

## Decisions so far

1. **[Released Package Contract Audit](tickets/WF-001-released-package-contract-audit.md) is closed.** The inventory classifies installed capabilities as HTTP, operator, worker or composition and leaves exact operation dispositions to WF-008.
2. **[Local Development Runtime Contract](tickets/WF-002-local-development-runtime-contract.md) is closed.** Share HTTPS ingress, not application data. Teardown preserves primary application data but removes TASK worktree application storage and all selected checkout test storage.
3. **[Slim ADR and OpenAPI Contract](tickets/WF-003-slim-adr-and-openapi-contract.md) is closed.** [ADR 0002](../../adr/0002-http-and-openapi-contract.md) preserves `/api/v1` and defines one private generated OpenAPI 3.1 document.
4. **[Doctrine Persistence and Bootstrap Contract](tickets/WF-004-doctrine-persistence-and-bootstrap-contract.md) is closed.** Slim will use its own PostgreSQL DBAL adapters, explicit versioned migrations, transactional audit, and separate command-bus bootstrap commits.
5. **[Authentication and Account Security Contract](tickets/WF-005-authentication-and-account-security-contract.md) is closed.** Slim's account baseline and signing policy are approved. The MVP requires durable account-security audit and defers bulk sign-out.
6. **[Principal and Authorization Mapping](tickets/WF-006-principal-and-authorization-mapping.md) is closed.** The MVP admits human Users only, uses live authorization, and requires explicit Super Admin grants and durable authorization audit. The seeder mechanism is deferred.
7. **[Workers, Scheduling, and Mercure Contract](tickets/WF-007-workers-scheduling-and-mercure-contract.md) is closed.** Use recoverable scheduled credential delivery and best-effort post-commit Mercure. The approved Users, Roles and membership payloads stay disabled until Slim verifies topic access and subscription expiry.
8. **[Complete Operation Matrix](tickets/WF-008-complete-operation-matrix.md) is closed.** The Slim crosswalk preserves 12 registered routes and uses the Symfony reference for 24 candidate routes. Swagger remains read-only.
9. **[React SPA Adoption and Slim Adaptation](tickets/WF-009-react-spa-adoption-and-slim-adaptation.md) is closed.** Slim owns the host, uses public React package exports and refetches after realtime reconnect. The owning work verifies new behavior in Slim's real HTTPS environment.
10. **[Implementation Handoff Acceptance Contract](tickets/WF-010-implementation-handoff-acceptance-contract.md) is closed.** The approved EPIC, requirement TICKETs and TASKs are written and linked. Runtime verification belongs to the implementation work.

## Tickets

| Ticket | Type | Mode | Status | Depends On | Gate |
|---|---|---|---|---|---|
| [WF-001 — Released Package Contract Audit](tickets/WF-001-released-package-contract-audit.md) | Research | AFK | **Closed** | — | — |
| [WF-002 — Local Development Runtime Contract](tickets/WF-002-local-development-runtime-contract.md) | Grilling | HITL | **Closed** | — | — |
| [WF-003 — Slim ADR and OpenAPI Contract](tickets/WF-003-slim-adr-and-openapi-contract.md) | Prototype | HITL | **Closed** | WF-001, WF-002 | — |
| [WF-004 — Doctrine Persistence and Bootstrap Contract](tickets/WF-004-doctrine-persistence-and-bootstrap-contract.md) | Prototype | HITL | **Closed** | WF-001, WF-003 | — |
| [WF-005 — Authentication and Account Security Contract](tickets/WF-005-authentication-and-account-security-contract.md) | Grilling | HITL | **Closed** | WF-003, WF-004 | Completed Agent OS authentication contract |
| [WF-006 — Principal and Authorization Mapping](tickets/WF-006-principal-and-authorization-mapping.md) | Grilling | HITL | **Closed** | WF-004, WF-005 | — |
| [WF-007 — Workers, Scheduling, and Mercure Contract](tickets/WF-007-workers-scheduling-and-mercure-contract.md) | Prototype | HITL | **Closed** | WF-002, WF-005, WF-006 | Met: approved Symfony design |
| [WF-008 — Complete Operation Matrix](tickets/WF-008-complete-operation-matrix.md) | Research | AFK | **Closed** | WF-001, WF-003 through WF-007 | Met: approved Symfony matrix and matching release revisions |
| [WF-009 — React SPA Adoption and Slim Adaptation](tickets/WF-009-react-spa-adoption-and-slim-adaptation.md) | Prototype | HITL | **Closed** | WF-005, WF-008 | Met: published package and accepted scoped Slim baseline |
| [WF-010 — Implementation Handoff Acceptance Contract](tickets/WF-010-implementation-handoff-acceptance-contract.md) | Grilling | HITL | **Closed** | WF-001 through WF-009 | Met: maintainer approved the handoff |

## Blocking relationships

```text
Released Common + AccessControl capability inventory ──→ WF-001 ──┬──→ WF-003 ──→ WF-004 ──→ WF-005 ──→ WF-006 ──→ WF-007 ──┐
                                             │         │           │                    │              │
WF-002 ──────────────────────────────────────┘         └───────────┴────────────────────┴──→ WF-008 ──┤
WF-005 ─────────────────────────────────────────────────────────────────────────────────────→ WF-009 ──┤
WF-008 ─────────────────────────────────────────────────────────────────────────────────────→ WF-009 ──┤
WF-001 through WF-009 ──────────────────────────────────────────────────────────────────────→ WF-010
```

## Frontier

None.

## Resolution

The first administrator path runs through [TICKET-00020](../../tickets/archive/00020-TICKET.md) and [TASK-00038](../../tasks/archive/00038-TASK.md).

### Implementation handoff

[EPIC-00005 — Complete Slim's local AccessControl starter](../../epics/archive/00005-EPIC.md) is written and approved under
[WF-010](tickets/WF-010-implementation-handoff-acceptance-contract.md#approved-destination-complete-slims-local-accesscontrol-starter).
It covers uncovered local requirements without duplicating the existing account EPIC. The EPIC links its six
accepted requirement TICKETs, each with its approved TASKs. Use the [Board](../../tasks/BOARD.md) for execution
selection. These records complete the planning handoff; they do not claim implementation, runtime acceptance
or publication.

## Not yet specified (fog)

- The approved WF-002 runtime policy leaves concrete image pins, probes, timeouts, volume layouts and environment
  variables to the work that implements each affected service.
- The approved WF-003 contract leaves exact additional operations and schemas to WF-008, and production OpenAPI
  3.1 tooling and runtime parity to the owning implementation work.
- The approved WF-004 contract leaves exact SQL mappings and baseline checks to the work that adopts it.
  The fixture seeder and transition for existing grants are deferred under WF-006. WF-008 owns the exact
  operation-to-permission inventory.
- The approved WF-007 contract leaves worker and hub wiring and runtime verification to the owning implementation.
- The approved WF-008 crosswalk leaves concrete Slim Action/Responder wiring and runtime parity checks to each
  operation's implementation owner.
- The approved WF-009 contract leaves generated types and real browser verification to the work that needs them.
- WF-010's approved handoff leaves exact TICKET boundaries and vertical TASK slicing to the subsequent planning phases.

## Out of scope

- Production deployment, infrastructure provisioning, DNS, release qualification, package publication, tags, or
  production-readiness certification.
- Public self-registration unless separately authorized by a future local contract.
- Copying Fight Common or Fight AccessControl internals into Slim.
- A new shared frontend package or any coupling that prevents Slim's `client/` from being independently edited.
- Implementing containers, routes, schemas, persistence, authentication, workers, realtime, or client behavior while
  this map is being charted.
