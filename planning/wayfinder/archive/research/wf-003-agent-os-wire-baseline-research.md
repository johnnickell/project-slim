# WF-003 research: Fight Agent OS HTTP reference

## Question and answer

What can Slim reuse from Fight Agent OS without inheriting its application policy or breaking Slim's existing client? Reuse the capability-first Action/Responder split, bounded request validation, safe JSend projection and distinct credential/authority checks. The reference neither establishes a new Slim route prefix nor qualifies OpenAPI 3.1 generation.

## Evidence boundary

Inspected the Fight Agent OS route config, source attributes, middleware, Responders and selected test assertions at commit `125f55ff001d0e9de897035c3ad29dc24722c4d3`. This is a source baseline: no upstream tests, generated export, Slim runtime probes or production ingress qualification ran. Both locks select Common v1.5.1 and AccessControl v0.11.0. Upstream installation policy, cookie identity, grant catalog, input limits, and timing values are not package defaults. WF-008 owns the eventual exact operation list.

## Routes worth comparing

All paths below are relative to the Agent OS `/api/v1` prefix. [Routes](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/config/routes/01-api-v1.php) select the owning [Actions](https://github.com/johnnickell/fight-agent-os/tree/125f55ff001d0e9de897035c3ad29dc24722c4d3/src/Adapter/Http/Action/Api/V1) and [Responders](https://github.com/johnnickell/fight-agent-os/tree/125f55ff001d0e9de897035c3ad29dc24722c4d3/src/Adapter/Http/Responder/Api/V1). The success payloads below are JSend `data`.

| Family | Reference methods and operation IDs | Payload boundary |
| --- | --- | --- |
| Session | `GET /auth/csrf` (`getCsrfProof`); `POST /auth/login`, `/auth/refresh`, `/auth/logout` (`login`, `refresh`, `logout`) | Proof is `{proof,expires_at}`, not authority. Login takes `{email,password,remember}`; refresh/logout take `{}` and use the scoped refresh cookie. Login/refresh return only `{access_token,issued_at,expires_at}`; logout returns `null`. |
| Current authority and sessions | `GET /me` (`readCurrentPrincipal`); `GET /me/sessions`, `GET /users/{userId}/sessions` (`listOwnedSessions`, `listUserSessions`); `DELETE /me/sessions/{sessionId}`, `DELETE /users/{userId}/sessions/{sessionId}` (`revokeOwnedSession`, `revokeUserSession`) | Current principal projects `user_id,email,roles,permissions`. Session list projects safe paged rows. Own revocation takes `{}`; current target gets a typed 409 `data.intent:"use_logout"`. Admin revocation separately admits the target and takes an audit `reason`. |
| Role and Permission catalog | `GET /roles`, `/roles/{roleId}`, `/permissions`, `/permissions/{permissionId}`, `/roles/{roleId}/permissions` (`listRoles`, `getRole`, `listPermissions`, `getPermission`, `getRoleMembership`) | Safe catalog projections. Lists use `page,per_page,total_pages,total_records,records`; membership returns `role_id,revision,permissions` from one snapshot and requires both read grants. |
| Role and User administration | `POST /roles`, `PATCH`/`DELETE /roles/{roleId}`, `PUT`/`DELETE /roles/{roleId}/permissions/{permissionId}` (`createCustomRole`, `renameCustomRole`, `removeCustomRole`, `grantCustomRolePermission`, `revokeCustomRolePermission`); `GET /users`, `/users/{userId}`, state changes at that User and its Role membership subpath | Creation returns 201 with `role_id`. Revision and confirmation fields are operation-specific. Managed policy, Super Admin rules and actual grants remain installation choices. No Permission CRUD. |
| Invitations and passwords | `POST /invitations`, `GET /invitations/{user_id}`, `POST …/retry`, `POST …/resend`, `PATCH …/email` (`issueInvitation`, `readInvitationStatus`, `retryInvitation`, `resendInvitation`, `correctInvitation`); `POST /auth/activate`, `/auth/password-reset`, `/auth/password-reset/complete`, `/auth/password/change` (`activateInvitation`, `requestPasswordReset`, `completePasswordReset`, `changePassword`) | Issuance result is not mailbox receipt. Retrying keeps the generation; resending replaces it. Reset request returns `{accepted:true}` without proving existence or delivery. Reset completion and password change revoke sessions and do not issue replacement tokens. No reference route for public registration or active email change. |

## Reusable behavior and limits

- **Authority and anti-forgery are separate.** Protected Actions resolve a Bearer access token against live User, session and permission state. Refresh and logout select the session from the opaque refresh cookie, not Bearer. Exact HTTPS Origin and nonce-cookie-bound `X-CSRF-Proof` guard the browser mutations that use the session cookie. Nonce proof is not identity. The source cookies are host-only, Secure, HttpOnly, SameSite=Strict and scoped to `/api/v1/auth`; both setting and clearing must agree if Slim changes any route base or cookie identity. See [Action security](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) and [session assertions](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/tests/Integration/Postgres/SessionLifecycleApiTest.php).
- **Safe errors are a contract.** Expected 4xx use bounded `fail`; unknown 500 and declared 503 use safe `error`. Preserve only declared and validated response headers: Bearer challenge on 401, router `Allow` on 405, approved `Retry-After` on 429/503. API responses are no-store; the source includes a bounded correlation ID. Terminal refresh clears both cookies; a recoverable rotation conflict leaves them unchanged and must not trigger an automatic replay. An uncertain response is not proof that a write rolled back. See [API boundary](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/src/Adapter/Http/Middleware/Api/ApiResponseBoundary.php), [safe error assertions](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/tests/Integration/Http/SafeErrorBoundaryTest.php) and [Slim's retained starter contract](../../../../docs/engineering/HTTP.md).
- **Source attributes are evidence, not parity by themselves.** Some Role mutation attributes list 404/409 without typed bodies. The invitation issuance Action describes its incomplete 503 as a fail, but its Responder declares `error` with limited partial evidence. The logout attribute declares cookie security, while the admitted no-cookie case can succeed without asserting a session existed. Compare routing, response projection and source tests where documentation disagrees.
- **Reuse the generation pattern, not the generator unchanged.** Agent OS [generates and validates OpenAPI 3.0.3](https://github.com/johnnickell/fight-agent-os/blob/125f55ff001d0e9de897035c3ad29dc24722c4d3/scripts/OpenApi/Document.php) from its own Action, Responder and shared schema sources. Slim calls for one **3.1** document. The installed AccessControl [component bootstrap](https://github.com/johnnickell/fight-access-control/blob/6258682512e2c8d76a3fa655dd633167bd8f55b6/openapi/bootstrap.php) is at `openapi/bootstrap.php`, not `resources/openapi/`. It loads component anchors for the consumer's scan, not a second spec. The [disposable prototype](#openapi-31-prototype) proves that the two sources can be scanned together for the sample below. No Slim dependency or production validator is selected here.

## First decision: one application base URL

Slim's [shipped account API](../../../../docs/engineering/LOCAL_ACCOUNT.md#browser-api-v1) and [client bootstrap](../../../../client/src/main.tsx) already use `/api/v1`, with auth cookies scoped to `/api/v1/auth`. The original `/api/v1/access` target would not be additive if applied to these existing routes: it changes route matching, client configuration and cookie paths together. Keeping `/api/v1` avoids that migration and matches the upstream reference. [WF-003](../tickets/WF-003-slim-adr-and-openapi-contract.md) records the maintainer's choice. No route or cookie changed during this study.

## OpenAPI 3.1 prototype

**Result:** A single attribute scan generated OpenAPI 3.1.0 with one illustrative Slim operation,
`GET /api/v1/permissions/{permissionId}` (`getPermission`). Its success envelope references the installed
`Fight.AccessControl.Permission` component, which references `Fight.AccessControl.PermissionName`. The generator
kept those two schemas and the declared Bearer security scheme, and dropped the unused catalog entries. The
prototype checked the exact route, operation, reference chain and component set; the cebe reader resolved and
validated the resulting document. No second spec was generated or merged.

Run from the Slim root while the ignored prototype exists:

```sh
php .runs/wayfinder/WF-003/prototype.php > .runs/wayfinder/WF-003/openapi.json
```

It used PHP 8.5.12, the existing sibling Fight Agent OS vendor tools (swagger-php 6.11.0 and
`devizzent/cebe-php-openapi` 1.1.5), and Slim's installed AccessControl v0.11.0 catalog. Nothing was installed.
Output SHA-256: `42cd91fe23bc1f2b70fe5691a472424ac43338a45df237cd03bc8b16d06e1e67`.
The two files in that ignored directory are disposable and may be removed together.

This proves one-pass generation and local reference resolution for a narrow document. It does not prove full
JSON Schema 2020-12 validation, route/response parity, stable regeneration with Slim-owned tooling, or Swagger
access control. The operation is illustrative; no route was registered or served.
