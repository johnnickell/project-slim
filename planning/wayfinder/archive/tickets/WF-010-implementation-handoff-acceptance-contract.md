# Implementation Handoff Acceptance Contract

**Labels:** `wayfinder:grilling`
**Mode:** HITL
**Status:** Closed
**Gate:** Met: maintainer approved the handoff
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-001, WF-002, WF-003, WF-004, WF-005, WF-006, WF-007, WF-008, WF-009

## Question

How should the closed Slim AccessControl decisions become a coherent EPIC, requirement TICKETs, and independently
verifiable vertical implementation TASKs with no unresolved architectural decisions hidden inside execution work?

## Must decide

- Confirm every preceding ticket is closed and its decisions are consistent, traceable, and free of unresolved fog
  required for implementation.
- Define one EPIC destination and coherent requirement TICKET boundaries spanning runtime, HTTP/OpenAPI, persistence/bootstrap,
  security/authorization, workers/realtime, operation delivery, and the SPA.
- Slice implementation TASKs vertically so each delivers observable product behavior with its required adapters,
  wiring, contract documentation, and meaningful tests.
- Define dependency ordering, integration seams, migration constraints, and safe parallel-work boundaries.
- Define acceptance evidence for unit code coverage, real integration boundaries, selected functional journeys,
  OpenAPI and generated-client drift, local Docker behavior, and the canonical `./bin/build` gate.
- Require one validated private, untracked Slim-generated OpenAPI 3.1 document and read-only authorized Swagger.
  Verify needed generated types, released package compatibility, access denial, refresh rotation and reuse, bootstrap
  outcomes, durable credential recovery, scheduler overlap, and Mercure's best-effort contract. Do not require a
  checked-in export, copied SPA, source-copy drift checks or Mercure outbox.
- Link the resulting EPIC, TICKETs, and TASKs from the closed map and leave release, deployment, and publication work
  outside the handoff unless separately authorized.

## Resolution boundary

This ticket proposes a handoff for approval after upstream decisions and reference evidence are settled. It does
not create broader EPIC, TICKET or TASK records before that approval. It does not implement behavior, publish a
release, deploy infrastructure or collapse multiple journeys into an unverifiable infrastructure-first TASK.

## Resolution

The maintainer approved the handoff. WF-001 through WF-009 are closed. The shipped React baseline passed the reference
gate for its slice; remaining browser and runtime work still needs Slim evidence. Read the
[operation crosswalk](../research/wf-008-slim-operation-matrix.md) alongside the upstream decisions.

### Approved destination: Complete Slim's local AccessControl starter

Create one follow-on EPIC through the normal EPIC handoff for the remaining work. Keep
[EPIC-00004](../../../epics/archive/00004-EPIC.md) as owner of the approved human-account and administration slices, including
[TICKET-00017](../../../tickets/archive/00017-TICKET.md) and [TICKET-00018](../../../tickets/archive/00018-TICKET.md). Do not duplicate
or reorder those TASKs. Reuse the shipped account baseline and [TASK-00031](../../../tasks/archive/00031-TASK.md)'s PostgreSQL
migration evidence within their actual scope. Reconcile overlap with configuration [TASK-00030](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00030-TASK.md)
and enrolled-origin [TASK-00033](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00033-TASK.md) during decomposition; neither is an automatic hold on
unrelated work. Keep any actual supplier prerequisite with its owning slice.

| Requirement area for decomposition | Independently verifiable outcome and boundary |
| --- | --- |
| Prepared local runtime | Start, check and stop the selected checkout's private services on the authorized origins under [WF-002](WF-002-local-development-runtime-contract.md). Prove isolation and exercise service failure and readiness through owning wrappers. Reuse existing configuration and origin scope; do not add host enrollment or production infrastructure. |
| Persistence and first-admin setup | Prove fresh migration and verified baseline adoption without changing existing authority, then prove the command-bus invitation and assignment outcomes, including truthful partial setup. Follow [WF-004](WF-004-doctrine-persistence-and-bootstrap-contract.md). Keep schema changes separate from grant changes; no duplicate migration or generic seeder. |
| Account protections | Add only gaps not already owned: durable account and authorization audit coupled to the owning write and the approved reset-request budget. Reuse the accepted login/session behavior and verify live admission and rollback at the changed boundaries under [WF-005](WF-005-authentication-and-account-security-contract.md) and [WF-006](WF-006-principal-and-authorization-mapping.md). Keep signing-key rotation and trusted source limits as prerequisites to their approved exposure, not reasons to block local account TASKs. |
| Authoritative API description | Generate and check the single private OpenAPI 3.1 document for registered operations; prove route and response parity for changed families. Add authorized read-only Swagger, not live calls. Keep published routes and operation IDs; use generated types only where a Slim-owned consumer needs them. Follow [WF-003](WF-003-slim-adr-and-openapi-contract.md), [WF-008](WF-008-complete-operation-matrix.md), and [WF-009](WF-009-react-spa-adoption-and-slim-adaptation.md). |
| Credential recovery | Run the same bounded delivery scan manually and on schedule. Prove overlap prevention and restart recovery on persisted work with private local capture. No Redis wake-up, new credential outbox or real mail delivery in this slice. |
| Private catalog updates | Qualify hub subscriptions and expiry before publishing any account payload. Then prove one committed, allowlisted change reaches its authorized view and refetch recovers from loss or reconnect. No Mercure outbox, replay guarantee, stand-alone Permission-definition events, or new writers. Reuse the shared client package under [WF-007](WF-007-workers-scheduling-and-mercure-contract.md) and WF-009. |

### Sequencing and acceptance

- Keep the existing Board as the only execution order. Use dependency edges only when the receiving slice needs a
  real prerequisite. Credential scans need prepared durable storage and a configured delivery path; account event
  publication needs verified topic admission and expiry plus the owning catalog mutation. Docs and client types
  describe registered operations; they do not create scope or substitute for runtime proof.
- Give each new TASK a user or operator outcome and the tests that prove it. Reuse accepted evidence where inputs
  and guarantees are unchanged. Use targeted real PostgreSQL and HTTPS browser evidence for changed boundaries,
  Slim's Unit-only coverage requirement and the owning `./bin/build`, followed by independent Review and QA.
  Keep actual package/runtime versions, denied and failure cases, checks and limits visible.
- Keep Agents, the fixture-seeder design and existing-grant rollout, bulk sign-out, wider Permission writes,
  public registration, production exposure, release and deployment outside this local implementation handoff.
  Carry production-only requirements forward without claiming production readiness.
- After approval, route the follow-on EPIC first, then its requirement TICKETs, then its TASKs. Link the resulting
  records from the map; do not declare decomposition or implementation complete merely because this decision closes.

**Planning handoff:** [EPIC-00005](../../../epics/archive/00005-EPIC.md) records the approved destination and links all six
accepted requirement TICKETs, each linking its approved TASKs. The last split was
[TICKET-00024](../../../tickets/archive/00024-TICKET.md). Decomposition is complete; use the Board to select implementation.
Existing Board priorities and execution authority are unchanged.
