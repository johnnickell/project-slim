# React SPA Adoption and Slim Adaptation

**Labels:** `wayfinder:prototype`
**Mode:** HITL
**Status:** Closed
**Gate:** Met: published React package and accepted Slim shell and sign-in baseline
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-005, WF-008

## Question

How should Slim extend its own React application under `client/` using the published shared frontend while
preserving Slim's API, accessibility and verification boundaries?

## Must decide

- Reuse acceptance evidence for Slim's shipped host and qualify remaining journeys against the exact published
  package and its public exports. Preserve Slim-owned, editable `client/` source.
- Keep Slim's build and output integration unless a named requirement needs a change. Verify the asset pipeline
  and route boundaries with the owning browser work rather than copying another starter's tooling.
- Regenerate OpenAPI client types from Slim's own one-pass spec and enforce drift without hand-maintained schemas.
- Adapt authentication startup, refresh, logout, revocation, authorization-aware navigation, errors, and recovery to
  the WF-005 and WF-008 contracts.
- Define Mercure subscription, reconnect, degraded behavior, and authoritative refetch UX.
- Establish responsive and accessible human journeys with focused browser evidence for the complete operation matrix.
- Keep reusable components behind public exports and host-specific changes in Slim. Review compatibility with
  the locked package rather than tracking drift from a copied source tree.

## Resolution boundary

This ticket settles adoption and adaptation. Use a disposable prototype only for an unresolved interaction. It
does not copy another SPA, create a new shared frontend package, implement remaining UI, or reveal private
source details in public artifacts.

## Resolution

The maintainer approved the frontend contract. WF-005 and WF-008 are closed. The 2026-10-24 direction selected Agent OS for an initial one-time SPA copy.
[Slim's later React EPIC](../../../epics/archive/00004-EPIC.md#decisions-so-far) explicitly superseded that choice for the
human-account slice. Agent OS [published and verified `@fight-systems/react-foundation@0.1.0`](https://github.com/johnnickell/fight-agent-os/blob/ecd3dc7f1e63493b43100418cc00e1d38bcc8290/planning/tasks/00599-TASK.md#published-release-and-independent-verification).
Slim [locks that exact version](../../../../client/package.json). [TASK-00029](../../../tasks/archive/00029-TASK.md) and
[TASK-00019](../../../tasks/archive/00019-TASK.md) record local acceptance of the shell and sign-in slice. That is not proof
of the remaining admin journeys or a realtime client.

### Approved policy: extend the published-package boundary

The maintainer approved the human-account ownership split for the wider map. Slim owns `client/`, routing,
branding, build and integration; shared account UI and controls come from the package's public exports. Do not
copy Agent OS's SPA, use deep imports, or fork the frontend package. Handle a missing reusable capability with
its package owner or in a bounded Slim-owned integration, without bypassing the public contract.

Reuse accepted shell and sign-in evidence instead of prototyping them again. Qualify only the remaining Slim
integration. The original one-time SPA copy and copy manifest are no longer required.

### Approved policy: browser behavior when Mercure drops

The maintainer approved keeping account views usable through normal authorized API reads and writes when the stream is
unavailable. Reconnect with a valid grant and refetch the open authorized view; coalesce duplicate notices.
Do not replace rows with event payloads, replay writes or start background polling by default. Distinguish a live
stream outage from an API failure: if the next read fails, show the view as unavailable or last verified rather
than claiming it is current. Loss of authorization clears protected data.

### Approved build, types and browser evidence

- Keep Slim's Vite/TypeScript build and its owned asset and route wiring. No replacement build or duplicated
  frontend suite. Keep the shared package pinned and consume its published types and public exports.
- Generate types for Slim-owned API consumers from Slim's single OpenAPI 3.1 document when those consumers need
  them. Check generated-type freshness and compilation in the owning lane. Do not regenerate the package's own
  types or maintain a second hand-written wire schema. Follow the private export and check contract in ADR 0002.
- Reuse accepted shell and sign-in evidence where inputs are unchanged. Verify added journeys in real Slim HTTPS:
  navigation and URL restoration, allowed and denied operations, session loss, keyboard and focus behavior, and
  narrow and wide layouts. Realtime work must demonstrate disconnect, authorized refetch on reconnect, and loss
  of authority without leaking data or replaying writes. Use a disposable prototype only if a concrete interaction
  remains unclear; these are implementation checks, not a separate duplicate planning gate.

This closes the planning decision. The owning implementation work must verify the added journeys; no new
prototype or implementation is authorized by this closeout.
