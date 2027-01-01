# Workers, Scheduling, and Mercure Contract

**Labels:** `wayfinder:prototype`
**Mode:** HITL
**Status:** Closed
**Gate:** Met for design: approved project-symfony realtime contract
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** WF-002, WF-005, WF-006

## Question

What reliable worker, scheduling, and private Mercure contract delivers background effects and realtime hints while
keeping authoritative state in the application APIs?

## Must decide

- Decide which work needs a broker. For Redis-backed work, define serialization, consumers, acknowledgements,
  retry, backoff, poison-message and failure inspection behavior.
- Keep required background work recoverable after commit. Keep Mercure best-effort and publish nothing on rollback.
- Classify which package events require delivery subscribers and which operations must remain synchronous.
- Define scheduled commands, cadence ownership, overlap prevention, idempotency, missed-run behavior, and operator
  execution.
- Define private Mercure topic schemas, publisher and subscriber authorization, token lifecycle, and tenant or
  principal isolation.
- Define reconnect, replay or loss tolerance, duplicate handling, ordering expectations, and degraded-mode UX.
- Require Mercure events to trigger authoritative refetch where correctness depends on current server state.
- Publish only explicitly approved, versioned event payloads on authorized private topics. Reject unauthorized
  subscriptions. The payload is not a grant to read the API or an authoritative state update.
- Define health and verification evidence for workers, scheduler, Redis, and Mercure in the local runtime.

## Resolution boundary

This ticket settles asynchronous, scheduled, and realtime contracts and may use disposable prototypes. It does not
implement subscribers or UI, treat Mercure as authoritative storage, or claim production operations readiness.
Exact wiring and runtime qualification belong to the work that adopts this contract.

## Resolution

The maintainer approved this contract and selected [project-symfony's approved delivery and realtime design](https://github.com/johnnickell/project-symfony/blob/64c71acd92e8f4019194e057ac0da097684f48f2/planning/wayfinder/tickets/WF-007-async-scheduling-realtime-contract.md#resolution)
as Slim's design reference, superseding the Agent OS realtime prerequisite. This clears the planning gate, not
runtime qualification. Symfony's [private subscription qualification](https://github.com/johnnickell/project-symfony/blob/64c71acd92e8f4019194e057ac0da097684f48f2/planning/tickets/00020-TICKET.md) is planned. Reuse the design rather than its framework wiring; WF-002 still owns Slim's runtime topology.

### Approved policy: explicit event payloads

Use approved event types and payloads rather than requiring invalidation-only messages. Publish only after commit,
on private topics with an explicitly approved audience for each payload. Do not publish the bus envelope,
credentials, or delivery data. The browser refetches authorized state on events and reconnect; payloads do not
replace current API authority. Before publishing account events, prove that the hub rejects unauthorized
subscriptions and ends already-open streams at subscriber-token expiry. Keep publication disabled until then.

### Approved policy: recoverable credential delivery

The maintainer approved Symfony's bounded scheduled scan for invitation and password-reset delivery. Use the
committed work records as authority, scan once per minute without overlapping scans, and recover eligible work
on the next scan after downtime. Keep a bounded manual command using the same path. Do not add a second outbox
or a Redis wake-up for this job. This does not remove Redis from WF-002 or settle the durable handoff for other
work. [Slim's account guide](../../../../docs/engineering/LOCAL_ACCOUNT.md) describes post-commit delivery today,
not a recurring retry worker.

### Approved policy: private subscription lifetime and revocation

The maintainer approved Symfony's short-lived private grant and the bounded window after permission loss. Use a separately signed subscriber token that
expires with the API access token. Grant topics from current catalog read permissions and recalculate on each
refresh. The browser replaces the stream grant on refresh and closes the stream on sign-out or loss of a grant.
The API still checks live authority on every refetch. An already-open stream may deliver approved payloads after
a permission change until its grant expires, at most 15 minutes; verify the hub's hard cutoff before publication.
If that exposure is not acceptable for a payload, leave it unpublished unless earlier cutoff is designed and proved.

### Approved Users payloads and topic boundaries

Use Symfony's approved catalog and membership events as candidates, retaining the released
canonical event names and unchanged payloads. Roles and Users topics require their respective read grants.
Role–Permission membership requires `READ_ROLES` and `READ_PERMISSIONS`; User–Role membership requires
`READ_USERS` and `READ_ROLES`. Before enabling an event, verify that everyone on its topic may see every field.

The maintainer approved Symfony's Users event set for Slim's private `READ_USERS` topic: `UserDisabled`,
`UserEnabled`, `UserRestored`, `UserInvited`, `PendingInvitationCorrected` and `UserActivated`. This includes
Symfony's approved email addresses, activation delivery record IDs and refresh session record ID. Verify every
field against Slim's topic audience before enabling publication. If a payload does not fit that audience, do not
publish it unchanged or silently trim it under the same canonical name. Keep credentials, delivery events and
general session activity out of Mercure.

### Approved policy: best-effort Mercure after commit

Dispatch catalog events and publish to Mercure only after commit. A rollback publishes nothing. A crash between
commit and dispatch, or an unavailable hub, may drop the notification without undoing the account change.
Recover on the next authorized API fetch, including after reconnect. No Mercure outbox, replay guarantee, or
ordering dependency. This does not weaken recoverable credential delivery or atomic audit.

### Approved remaining events and verification

- Adopt Symfony's `CustomRoleCreated`, `CustomRoleRenamed` and `CustomRoleRemoved` on the private Roles topic,
  `CustomRolePermissionGranted` and `CustomRolePermissionRevoked` on the Role–Permission topic, and
  `RoleAssignedToUser` and `RoleRemovedFromUser` on the User–Role topic. Use the approved intersection grants
  above for membership. Publish only after the exact payload and audience pass Slim verification. No standalone
  Permission-definition events, general event feed, or new mutation operations.
- Keep account changes synchronous. Use the approved scheduled scan for credential recovery and best-effort
  post-commit publication for catalog changes. Add no Redis queue for these flows; Redis remains part of the
  WF-002 runtime. Future queued operations need their own serialization, retry, failure and shutdown contracts.
- Require local evidence of non-overlapping scan and restart recovery, rollback with no publication, hub refusal
  and open-stream expiry, and refetch after loss, duplicates or reconnect. On stream failure the UI can still
  use the API; do not show stale stream data as current. Keep publication disabled until hub and payload checks pass.

This closes the planning decision. Publication stays disabled until the owning implementation passes the checks above.
