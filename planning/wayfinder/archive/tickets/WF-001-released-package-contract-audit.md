# Released Package Contract Audit

**Labels:** `wayfinder:research`
**Mode:** AFK
**Status:** Closed
**Gate:** —
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** —

## Question

What consumer-relevant public capabilities do the qualified released Fight Common and Fight AccessControl
packages expose, and which delivery boundary should intentionally own each capability in the Slim starter?
The current lock and installed release metadata agree on Common `v1.5.1` and AccessControl `v0.11.0`.
TASK-00006's Common `v1.4.0` / AccessControl `v0.8.0` qualification is historical.

## Must decide

- Audit installed release artifacts and public documentation rather than development branches or copied internals.
- Inventory every public command, query, result, event, service, port, value object, policy seam, and composition
  requirement relevant to a consumer.
- Classify every capability as HTTP, CLI/operator, worker/subscriber, or composition-only, with an explicit reason.
- Identify package prerequisites and unsupported or deliberately unexposed capabilities without manufacturing routes.
- Produce traceable evidence that WF-008 can turn into the complete operation matrix.

## Resolution boundary

This ticket establishes the authoritative released-package inventory and boundary classification. It does not choose
endpoint schemas, persistence adapters, security parameters, runtime topology, UI behavior, or implementation work.
Research remains gated until both versions can be installed as releases; a development alias is not release evidence.

## Resolution

The [released-package inventory](../research/wf-001-released-package-contract-audit-research.md) records the
installed artifacts, message and capability families, prerequisites, intended delivery boundaries and deliberately
unexposed seams. User-facing account journeys and selected authorized reads may use HTTP. Setup and policy
reconciliation are operator actions; durable delivery belongs to workers; infrastructure and internal model
objects stay in composition. These classifications do not authorize routes. WF-008 owns the exact operation matrix.

WF-003's package and runtime decision dependencies are satisfied. Its reusable Fight Agent OS wire contract
still needs qualification; this package audit does not establish that evidence.
