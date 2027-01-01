---
id: TICKET-00013
epic: EPIC-00002
title: Slim Starter Product and Walking-Slice Acceptance
status: done
order:
blocked_by:
---

# Slim Starter Product and Walking-Slice Acceptance

## Migration Provenance

Converted from PRD-00001 under [TASK-00001](../../tasks/archive/00001-TASK.md); see the [mapping](../../MIGRATION.md).
Parent EPIC-00002 is a migration-only grouping of this already-accepted foundation, not a new approval.
The body below preserves historical requirements and acceptance context, not fresh verification.
Implementation: [TASK-00011](../../tasks/archive/00011-TASK.md), formerly T-00001. No additional execution is authorized.

## Child TASK status projection

<!-- planning:children:start -->
| Order | Record | Parent | Status | Dependency history | Unfinished blockers | Location |
| --- | --- | --- | --- | --- | --- | --- |
| — | [TASK-00011 — Establish the Governed Slim Starter Foundation](../../tasks/archive/00011-TASK.md) | [TICKET-00013](00013-TICKET.md) | done | — | — | archived |
<!-- planning:children:end -->

## Historical Requirement Body

## Problem Statement

A new Slim starter project needs governed boundaries: explicit Fight Common container definitions, routes, middleware, handlers, HTTP, and presentation composition. Fight Common and Fight AccessControl must remain public Composer packages only.

## Solution

The bootstrap establishes a governed hello-world foundation with Docker-backed tooling, a canonical `./bin/build` gate, hosted CI, and public-source guidance.

## Implementation Decisions

- Repository-local planning, architecture, triage, and public-source guidance are canonical.
- Docker-backed Composer, PHPUnit, lifecycle, and build wrappers exist.
- `./bin/build` is the single noninteractive local and hosted gate.
- MIT, contribution, and security policies are present.

## Testing Decisions

- `./bin/build` validates the public Composer boundary and the Fight Common container-backed hello-world seam.
- Hosted CI invokes the exact same `./bin/build` command.

## Out of Scope

- Login, persistence, browser journeys, releases, tags, Packagist publication, template enablement, create-project distribution.

## Further Notes

Tickets: T-00001.