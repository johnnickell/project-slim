# Slim ADR and OpenAPI Contract

**Labels:** `wayfinder:prototype`
**Mode:** HITL
**Status:** Closed
**Gate:** —
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-001, WF-002

## Question

What Slim HTTP architecture and authoritative OpenAPI workflow preserve package boundaries while providing a stable,
typed versioned API contract without breaking the shipped account client?

## Must decide

- Apply the accepted Slim ownership ADR and source application's capability-first Action/Responder placement,
  retaining only demonstrated Slim integration differences.
- Settle command and query dispatch, request validation, authentication and authorization middleware, and the
  translation of application results into HTTP.
- Define typed JSend success, fail, and error envelopes plus validation, authorization, not-found, conflict,
  throttling, and unexpected-error behavior.
- Keep the shipped `/api/v1` base and group routes by capability. Settle content negotiation, identifiers and
  operation naming without changing existing paths or cookie scope.
- Generate one Slim-owned OpenAPI 3.1 document in one pass from installed Fight AccessControl `openapi/`
  components and Slim-owned Actions, request/response DTOs, routes, security declarations and project components;
  do not generate and merge separate specs.
- Own export and drift checks, the private generated artifact, Swagger UI, servers, tags, paths, operations,
  security schemes, status codes and framework errors. Qualify reusable paths, methods, operation IDs, payloads,
  safe errors and authentication behavior.
- Record the accepted architecture in a Slim-local ADR before implementation TASKs are created.

## Resolution boundary

This ticket settles HTTP structure and contract authority through a disposable prototype and ADR. It does not settle
the complete operation catalog, persistence mechanics, final security values, or production code. Exact endpoints and
schemas remain owned by WF-008.

## Resolution

Closed with maintainer approval of ADR 0002. The 2026-10-24 direction adopts the reusable Agent OS foundation instead of the earlier Symfony parity
assumption. [ADR 0001](../../../adr/0001-application-ownership-and-orchestration.md) now settles bounded ownership and
composition. [TASK-00010](../../../tasks/archive/00010-TASK.md) owns the starter's [bounded safe-error contract](../../../../docs/engineering/HTTP.md).
The [pinned Agent OS wire baseline](../research/wf-003-agent-os-wire-baseline-research.md) now records route and
payload examples, safe errors, credential and permission boundaries, and their limits. It establishes a source
reference, not runtime parity or a working Slim OpenAPI 3.1 generator.

The maintainer approved retaining `/api/v1`, matching both the shipped client and Fight Agent OS. Group routes
by capability, not by dependency package. The original `/api/v1/access` target is superseded: do not add an
alias or change the `/api/v1/auth` cookie scope.

The [disposable OpenAPI 3.1 prototype](../research/wf-003-agent-os-wire-baseline-research.md#openapi-31-prototype)
passed for one illustrative Slim operation. One scan included the reachable AccessControl schemas and excluded
unreferenced catalog entries. The reader resolved the references and validated the sample; this does not qualify
full JSON Schema validation or route parity. No production tooling or route changed.

Match Fight Agent OS's [export and validation workflow](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/docs/api/README.md#export-and-validate)
where compatible. Commit the source declarations and generator, not the JSON. `./bin/openapi export` explicitly
validates and replaces the private, ignored `var/openapi/openapi.json` outside `public/`. `./bin/openapi check`
regenerates in memory and fails if the artifact is missing or differs; it does not rewrite it. Generate a single
OpenAPI 3.1 document and retain only referenced package schemas. Do not expose the file as a static asset.

[ADR 0002](../../../adr/0002-http-and-openapi-contract.md) follows compatible Agent OS conventions and starts with
a read-only Swagger viewer. Qualify the actual OpenAPI 3.1 validator and route parity in the owning work rather
than treating the upstream 3.0.3 checks as proof. Exact Slim operations and any Swagger live-request allowlist
stay with WF-008. This closure unblocks WF-004 and does not authorize implementation.
