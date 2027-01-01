# ADR 0002: Keep one versioned HTTP contract and generate OpenAPI from it

- Status: Accepted
- Decision owner: Slim maintainer
- Context: [WF-003](../wayfinder/archive/tickets/WF-003-slim-adr-and-openapi-contract.md), [Agent OS wire reference and Slim prototype](../wayfinder/archive/research/wf-003-agent-os-wire-baseline-research.md)

## Context

Slim's shipped account client uses `/api/v1`. Fight Agent OS uses that same base and groups routes by capability.
[ADR 0001](0001-application-ownership-and-orchestration.md) already assigns Slim the HTTP boundary and the Fight packages
reusable behavior. This ADR defines how to document and extend that boundary, not new operations or a rewrite of
[the shipped account API](../../docs/engineering/LOCAL_ACCOUNT.md#browser-api-v1).

## Decision

### HTTP and authority

- Use `/api/v1`, with capability paths such as `/auth`, `/me` and `/roles`, not package namespaces. Preserve existing
  paths, identifiers and the `/api/v1/auth` cookie scope. Use explicit, stable operation IDs and snake_case JSON.
  Keep existing media and input rules; a new negotiation rule is a wire change, not a side effect of adding OpenAPI.
- Group Actions and Responders by capability. A thin `handle()` maps admitted input and trusted actor/target context
  to one use case, using the registered command or query bus when applicable. A `respond()` method presents safe
  results and owns status and headers; it does not fetch data, authorize or manage transactions. No raw bus endpoint,
  package copies or forwarding abstractions. Follow the [local HTTP standards](../../docs/engineering/STANDARDS.md#http).
- Match the route before applying its declared authority and bounded input validation. Check protected operations against
  the current principal and exact permission, not a role label or token claim alone. Preserve the distinction between
  Bearer-protected requests and browser flows using the refresh cookie and same-origin/CSRF proof. A proof is not identity.
  Owning use cases still enforce target and state rules; publishing a schema or displaying an action grants no authority.
- Keep typed JSend `success`, `fail` and `error` for versioned JSON responses. Describe safe outcomes the operation
  actually emits: validation and expected refusals, not-found and conflicts, throttling, temporary unavailability and
  unexpected failure. Preserve the shipped `WWW-Authenticate`, `Allow`, validated retry hints, `Cache-Control: no-store`
  and bounded correlation IDs where applicable. Use Common's safe failure boundary and explicit Slim mappings; never
  project raw exceptions, secrets or submitted data. Do not change the public shell or starter routes to fit a new schema.

### OpenAPI and Swagger

- Generate **one OpenAPI 3.1** document in one pass. Use Slim's owned operation and schema declarations, tied to its
  routes and actual response/security behavior. Include the referenced schemas from the installed AccessControl
  `openapi/` catalog; do not publish unused components or merge separate specs. Use document-local references and
  relative server URLs that do not bake in a checkout host. Exclude runtime values, credentials and private examples.
- Follow Agent OS for export and freshness. Commit declarations and tooling, not the generated JSON. `./bin/openapi export`
  explicitly generates and validates the document before replacing ignored `var/openapi/openapi.json` outside `public/`.
  `./bin/openapi check` regenerates in memory, fails on missing or differing output, and never repairs it. Reuse the owning
  checks in existing verification; do not add a second generator, gate or duplicate suite.
- Serve Swagger and its document through the application, not static hosting. Match the Agent OS pattern: the exact
  environment allowlist controls eligibility, not authorization; both the viewer setup and document read need sign-in
  and an explicit current documentation permission. Debug grants no access. Start read-only; any live requests need
  explicit operation-level approval and the same normal authorization as other clients.

## Consequences

- Existing account routes and the client do not migrate. Exact additional routes, operation IDs, schemas and any Swagger
  live-request allowlist belong to [WF-008](../wayfinder/archive/tickets/WF-008-complete-operation-matrix.md). Persistence and
  final token, session and authority policy belong to their own decisions.
- The disposable prototype proved generation and reference resolution for one operation, not full OpenAPI 3.1
  validation or runtime parity. The owning work must verify its actual 3.1 tooling and compare representative responses
  and security behavior with the generated contract. Agent OS's 3.0.3 validator is reference evidence, not proof for Slim.
- This decision changes no running route, dependency, cookie or deployment. Implementation needs separately authorized work.
