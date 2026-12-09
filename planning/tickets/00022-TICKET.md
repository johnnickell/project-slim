---
id: TICKET-00022
epic: EPIC-00005
title: Generate and serve the private API contract
status: ready-for-agent
order:
blocked_by:
---

# Generate and serve the private API contract

## Problem and Outcome

Developers can generate and verify one current OpenAPI 3.1 contract for registered Slim operations and inspect it
through authorized read-only Swagger. Follow [ADR 0002](../adr/0002-http-and-openapi-contract.md) and the
[operation crosswalk](../wayfinder/research/wf-008-slim-operation-matrix.md).

## Included Use Cases

Export one private, untracked document from Slim-owned operation declarations and reachable released package schemas.
Check reference validity and freshness without writing. The viewer and document both require an eligible environment,
sign-in and live documentation permission; debug grants none. Only document registered behavior, including actual
admission and safe JSend outcomes. Preserve paths, published operation IDs and the account wire contract. Generate
types only for Slim-owned consumers that need them. No product state change or domain event follows export or read.

## Exclusions

No checked-in generated JSON, static public document, live requests from Swagger, second schema source, package type
rewrite, or API operations added merely to expand the specification.

## Dependencies and Sequencing

Begin with registered account operations; later route owners verify updated declarations with their actual changes.
Do not wait for all candidate HTTP operations or duplicate their route and schema work. Reuse the published React
package's own types under [WF-009](../wayfinder/tickets/WF-009-react-spa-adoption-and-slim-adaptation.md).

## Acceptance Criteria

- [ ] **AC-01:** Explicit export produces a validated OpenAPI 3.1 document with stable operation IDs, document-local
  references and reachable schemas only. Missing or stale output fails the read-only check without repair.
- [ ] **AC-02:** Documented operations match the selected registered paths, inputs, replies and security behavior.
  Generated Slim-owned types, where needed, pass freshness and compilation checks without a second wire schema.
- [ ] **AC-03:** An authorized local viewer can read the document but cannot send live requests through Swagger.
  Ineligible environments, absent sessions and missing permission cannot read the viewer or document.

## Verification

Exercise the exporter, validator and freshness commands directly. Use focused real HTTP/browser checks for route
parity and denied access; use the canonical `./bin/build` gate. Reference-host schema validation is not Slim proof.

## Implementation Handoff

The maintainer approved [TASK-00041 — Export and check the private OpenAPI 3.1 contract](../tasks/00041-TASK.md)
and [TASK-00042 — Serve authorized read-only Swagger](../tasks/00042-TASK.md). The viewer depends on the private
export. No separate generated-types TASK is needed without a Slim-owned consumer.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00041 — Export and check the private OpenAPI 3.1 contract](../tasks/00041-TASK.md) | [TICKET-00022](00022-TICKET.md) | ready-for-agent | — | — | live |
| — | [TASK-00042 — Serve authorized read-only Swagger](../tasks/00042-TASK.md) | [TICKET-00022](00022-TICKET.md) | ready-for-agent | [TASK-00041](../tasks/00041-TASK.md) | [TASK-00041](../tasks/00041-TASK.md) | live |
<!-- planning:children:end -->

## Progress

The requirement and both TASK slices are accepted. No implementation or runtime verification has run.
