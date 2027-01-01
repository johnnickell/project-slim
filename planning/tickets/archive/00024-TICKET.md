---
id: TICKET-00024
epic: EPIC-00005
title: Refresh authorized account views through Mercure
status: wontfix
order:
blocked_by:
---

# Refresh authorized account views through Mercure

## Problem and Outcome

An authorized user sees approved committed catalog changes in the existing UI. The API remains authoritative when
an event is missed, duplicated or delayed, or the stream is unavailable.

## Included Use Cases

Issue the separately signed subscriber token in `rtt` with the same expiry as the access token and only currently
allowed topics. The same-origin browser stream uses the inner token in its Authorization header and replaces its
grant on refresh. After commit, publish only the approved Users, Roles and membership events and unchanged
payloads to their permitted audience. Membership topics require both relevant read grants. Refetch the authorized
view on a notice or reconnect; on sign-out or loss of authority stop the stream and clear protected data. Follow
[WF-007](../../wayfinder/archive/tickets/WF-007-workers-scheduling-and-mercure-contract.md),
[WF-008](../../wayfinder/archive/tickets/WF-008-complete-operation-matrix.md) and
[WF-009](../../wayfinder/archive/tickets/WF-009-react-spa-adoption-and-slim-adaptation.md).

## Exclusions

No new mutation or token endpoint, public topic, credentials or mail delivery events, Permission-definition events,
general event feed, outbox, browser replay or default polling. A subscription grant is not API permission.

## Dependencies and Sequencing

Establish the private hub runtime with TICKET-00019's owning slice. Qualify the hub with account publication
still disabled. Publishing each event needs an implemented, approved originating operation; reuse existing
operations where available and do not block on unrelated catalog work.

## Acceptance Criteria

- [ ] **AC-01:** The actual hub denies absent, wrong-topic and expired grants and the outer access JWT. Renewal
  reevaluates current permissions. Verify that already-open streams stop at subscriber-token expiry before
  enabling account publication. API authorization changes apply immediately to reads and writes.
- [ ] **AC-02:** Only the approved committed event/audience pairs are published; every field is readable by the
  intended topic audience. Rollback and rejected writes publish nothing. A missed notification leaves the
  committed account change intact.
- [ ] **AC-03:** A representative authorized view refetches after a committed change, duplicate or reconnect.
  Normal authorized API use continues when the stream drops; loss of authority clears private data and no
  write is replayed.

## Verification

Use a real isolated hub and Slim HTTPS browser contexts to prove topic isolation, open-stream expiry, payload
visibility and recovery. Use owning commands and `./bin/build`; keep account publication disabled where evidence
is missing. No production realtime guarantee follows from local checks.

## Implementation Handoff

The maintainer approved [TASK-00045 — Qualify private account subscriptions](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00045-TASK.md),
[TASK-00046 — Refresh Roles and Role–Permission views](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00046-TASK.md) and
[TASK-00047 — Refresh Users and User–Role views](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00047-TASK.md). Publish no account payloads before hub
qualification. Each publication slice also depends on its existing mutation owners, not on the other publisher.

## Child TASK status projection

<!-- planning:children:start -->
None.
<!-- planning:children:end -->

## Progress

The requirement and all three TASK slices are accepted. No implementation or runtime verification has run.
