# WF-008: Slim operation matrix — reference crosswalk

## Question and finding

Can Slim use Symfony's account matrix without changing its shipped contract or exposing package internals? Yes, as a
planning baseline. Both locks select AccessControl `v0.11.0` (`6258682512e2c8d76a3fa655dd633167bd8f55b6`) and
Common `v1.5.1` (`c73690164a9f112dbf14d774c56a7c01519b88aa`). The [Symfony matrix][symfony-matrix] declares
36 account operations. Twelve match routes already registered in [Slim][slim-routes]; the other 24 are candidates
within the approved human-account TASK scopes, not shipped Slim routes or independent verification.

The Symfony matrix is the reference for candidate methods, paths, permission names, operation ID suffixes and
schema links. Read it with the Slim overrides below; do not copy controllers, middleware, generated schemas or
Symfony-only response semantics. Slim's [ADR 0002][http-adr] owns one private OpenAPI 3.1 artifact. A separate
same-origin Mercure stream is not a 37th account API operation. This pass did not run either application.

## Registered Slim routes: preserve the actual contract

Paths are relative to `/api/v1`. The [account guide][account] owns the documented inputs, responses, scopes and
refusals. Actions below use `AccountResponder` except the owned-session list, which uses `OwnedSessionsResponder`.
Keep existing route names, paths, methods, cookie scopes and operation IDs where already published. Route names
are not proof of OpenAPI IDs. The reference matrix fills planning gaps, not overrides in shipped behavior.

| Method and path | Slim Action | Operation target |
| --- | --- | --- |
| GET `/auth/csrf` | `CsrfAction` | Slim browser nonce proof; no account authentication |
| GET `/validations/{form}` | `ValidationAction` | Slim allowlisted public form metadata |
| GET `/me` | `CurrentPrincipalAction` | Slim current persisted User, session and explicit grants |
| POST `/auth/activate` | `ActivateAction` | `UserAuthentication::activate` |
| POST `/auth/login` | `LoginAction` | `UserAuthentication::login` |
| POST `/auth/refresh` | `RefreshAction` | `SessionLifecycle::refresh` |
| POST `/auth/logout` | `LogoutAction` | `SessionLifecycle::logout` when a refresh credential is present; safe cleanup otherwise |
| POST `/auth/password-reset` | `RequestPasswordResetAction` | `RequestPasswordReset` through the command bus |
| POST `/auth/password-reset/complete` | `CompletePasswordResetAction` | `PasswordManagement::resetPassword` |
| POST `/auth/password/change` | `ChangePasswordAction` | `PasswordManagement::changePassword` with live caller authority |
| GET `/me/sessions` | `ListOwnedSessionsAction` | `ListActiveSessions` for the admitted owner; `READ_OWN_SESSIONS` |
| DELETE `/me/sessions/{sessionId}` | `RevokeOwnedSessionAction` | `RevokeSession` through the command bus; `DELETE_OWN_SESSIONS`, not the current session |

Use Slim's Origin and CSRF rules and its actual denial and conflict outcomes. For example, Slim documents a safe
`401` for a well-formed refused reset credential; the Symfony matrix lists different reset outcomes. Session
conflict, failed admissions, safe logout cleanup and reset success must not silently become reference-host behavior.
The account write owns the state transaction; independently committed admission is not refunded on refusal.
Preserve WF-005's approved audit and rate-limit additions as required work, not claims about the registered routes.

## Candidate account routes: use the named Slim owner

References in the table select the exact Symfony rows. Each local TASK remains the authority on behavior and scope.
Use Slim-owned Actions, safe Responders and the configured buses or public synchronous services. Do not invent
class names for unimplemented Actions or claim that a future response schema is already verified.

| Candidate operations | Slim owner | Slim constraint |
| --- | --- | --- |
| Roles list/detail, role membership, Permissions list/detail (5) | [TASK-00022](../../../tasks/archive/00022-TASK.md) | Membership requires both `READ_ROLES` and `READ_PERMISSIONS`. Sort by Name, ID or Created before paging with stable ID ties. No writes. |
| Create, rename and remove custom Role; grant and revoke one Role permission (5) | [TASK-00023](../../../tasks/archive/00023-TASK.md) | Separate write authority, protected managed roles and tiers; reject stale intent and require refetch/reconfirmation, not replay. Audit commits with the change. |
| Users list/detail (2) | [TASK-00024](../../../tasks/archive/00024-TASK.md) | `READ_USERS`, safe Views, ID and Created only; no search or filters. |
| Issue, read status, correct pending email, resend and retry invitation (5) | [TASK-00025](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00025-TASK.md) | Explicit elevation and confirmation when applicable. Invitation and assignment have separate commits. Status is not proof of receipt; do not repeat issuance after uncertain progress. |
| Disable, enable and restore User (3) | [TASK-00026](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00026-TASK.md) | Target and lifecycle guards. Disable retires sessions; enable/restore does not revive old sessions. Restore of eligible fixture state does not add User deletion. |
| Assign and remove a User Role (2) | [TASK-00027](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00027-TASK.md) | Current actor/target checks and explicit elevation where applicable. Audit commits with the assignment change. |
| List and revoke other-user sessions (2) | [TASK-00028](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00028-TASK.md) | Separate read/revoke admission and target checks. Revoke only the selected eligible session; restricted reason in atomic audit, not a realtime payload. |

Use the approved WF-007 event types and audiences, not every event emitted by these operations. Account changes
remain synchronous; later catalog notifications are best-effort after commit and do not supply read authority.

## Non-HTTP and deliberately deferred capabilities

Slim's [WF-001 release inventory][slim-release] and the [Symfony package cross-check][symfony-release] account for
all 39 registered commands and 22 queries at the same release. Commands and queries not selected above remain
outside account HTTP unless a separate decision approves them. In particular:

- **Operator:** first-admin bootstrap through registered commands; future managed-policy preview and reconciliation
  via application-owned fixtures under WF-006. No policy write endpoint or migration that silently changes grants.
- **Scheduled/worker:** due and expired invitation/reset work, delivery and expiry use committed records, bounded
  scans and the existing public package worker operations. Keep internal delivery queries out of generic HTTP.
- **Composition:** transactions, current-principal resolution, repository and audit ports, token signing and
  delivery plumbing provide requirements for host wiring, not routes. Verify admission and transaction behavior
  through owning operations; package events are not new endpoints.
- **Deferred or excluded:** public registration and pending-registration recovery, User deletion, active-user
  email change, Permission-definition writes, Feature administration, and Agent provisioning, authentication,
  administration and maintenance. Do not copy Agent OS Project/Workspace routes or expose a generic event feed.

## Approved wire rules and implementation handoff

1. Methods and paths for all 24 candidate rows are approved from the reference. Preserve Slim's registered ones
   and any published IDs; otherwise use the `account_`-prefixed reference IDs. Reconcile reference schemas and
   statuses with Slim's owning requirements. Implementation owns missing concrete Actions, Responders and runtime
   proof; no Symfony row counts as verified in Slim.
2. The embedded `rtt` subscriber token is approved, with no new account endpoint. WF-007 still owns the lifetime,
   topic permissions, separate signing and hub expiry gate.
3. Swagger stays read-only; there is no live-request allowlist. Keep OpenAPI generation and actual route parity
   checks with the owning implementation.

[slim-routes]: ../../../config/routes/01-account.php
[account]: ../../../docs/engineering/LOCAL_ACCOUNT.md#browser-api-v1
[http-adr]: ../../adr/0002-http-and-openapi-contract.md
[slim-release]: wf-001-released-package-contract-audit-research.md
[symfony-matrix]: https://github.com/johnnickell/project-symfony/blob/64c71acd92e8f4019194e057ac0da097684f48f2/planning/wayfinder/research/WF-008-http-operation-matrix.md
[symfony-release]: https://github.com/johnnickell/project-symfony/blob/64c71acd92e8f4019194e057ac0da097684f48f2/planning/wayfinder/research/WF-001-v0.11.0-operation-inventory.md
