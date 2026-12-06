# Activate the first local administrator

Use the checkout's own trusted HTTPS preview. These commands do not enroll a domain, install a CA, or change
another checkout. Set up the [isolated runtime and HTTPS preview](LOCAL_TOOLING.md#local-qa-and-shared-https) first,
then run this from the selected worktree:

```sh
./bin/exec php scripts/prepare-account.php https://your-exact-preview-host
./bin/exec php scripts/invite-first-admin.php first-admin@example.test
```

Replace the example origin with the exact lowercase HTTPS origin shown by your preview, without a trailing slash.
Use a synthetic mailbox address with a regular local part and domain. Preparation is repeatable on the same origin;
it migrates the checkout-owned SQLite database and prepares separate admission storage. `var/account/` is private
and ignored. It contains independent signing-root and delivery secrets. The access-token, CSRF and admission keys
use separate derivation labels; none uses `APP_HMAC_SECRET`. Keep the private directory, its keys and captured
messages out of logs, screenshots, traces and version control. Settings and captured mail are published
atomically without replacing an existing file. Slim refuses to write private contents if PHP allocates a temporary
file outside the intended directory.

Open the invitation from the one captured `.eml` under `var/account/mail/` in a new browser tab. Do not print or
paste the link into a terminal or a shared log. Choose a synthetic password (12–128 Unicode code points), confirm it,
then continue to the Project Slim workspace. Sign out and use `/sign-in` to sign in again. Reload restores a usable
session. Browser restart is supported only when “Keep me signed in on this device” is selected and the server session
has not expired.

The CLI atomically saves the managed administrator Role, its pending User with that Role, the one-time setup claim,
and the invitation with durable delivery state. The trusted Common command bus dispatches the package's delivery
worker only after commit. If capture fails, rerun the same command with the same canonical address after delivery
is due. It recovers the existing delivery rather than replacing keys, granting another Role, or issuing another
invitation. A different address is refused. An expired or consumed invitation cannot activate an account; there is
no public registration, resend, recovery, or ongoing administration in this slice.

## Request and persistence boundaries

```text
Trusted CLI -> InviteFirstAdmin (Slim Application) -> fenced SQLite transaction
  New claim: Role + User + private ActivationGrant + singleton claim commit together
  Same address: reuse existing grant; different address: refuse without issuance
  After commit, when due: Common CommandBus -> AccessControl worker -> private .eml
  Delivery failure: report stored outcome; the same address can retry when due

Trusted preview -> Slim browser policy and exact transport -> safe Common failure boundary
  -> Slim error translation -> same-origin policy -> router
  -> matched input -> CSRF/admission guard -> named Action
  -> AccessControl authentication/session service -> shared account transaction
  -> Slim Responder -> no-store JSON + scoped cookies (safe failures get the browser policy too)

Refresh: recent stale -> 409, no credential or session change
         terminal stale -> 401, cookie clearing and containment of only the affected family
GET /me: signed claims + live SQLite snapshot of User, session and Role -> safe view or 401
```

This view describes the [CLI](../../scripts/invite-first-admin.php), [Application use case](../../src/Application/Account/InviteFirstAdmin.php),
[SQLite transaction](../../src/Adapter/Persistence/Account/SqliteAccountUnitOfWork.php),
[Slim pipeline](../../config/middleware.php), [browser policy](../../src/Adapter/Http/Account/AccountApiBoundary.php),
[refresh Action](../../src/Adapter/Http/Account/RefreshAction.php) and
[live principal reader](../../src/Adapter/Persistence/Account/CurrentAccountPrincipal.php) at this document's revision.

The existing private Compose TLS gateway validates Host and SNI and connects to a Unix socket; its checkout relay
is the network peer seen by the local PHP service. Slim accepts that single named relay's address on this isolated
network, or a trusted server's direct HTTPS indication. It never promotes `Forwarded` headers or accepts the
loopback HTTP readiness path as account transport. Preview TLS validation does not qualify production ingress or
an arbitrary proxy. The separate local admission database commits independently of credential verification:
five login attempts per canonical address and 300 admitted submissions per operation per 15 minutes. It stores
purpose-keyed digests, not addresses. Do not treat relay peers as production client addresses.

## Browser API v1

The HTTPS shell adds `data-account-schema="2"` at the root. [Slim's client](../../client/src/main.tsx) consumes the
released `@fight-systems/react-foundation` **0.1.0** public `/account`, `/controls` and `/styles.css` exports. Activation
intake uses the package's one-time fragment capture before theme or React setup and removes the fragment from
browser history. The server never receives the mail fragment in a navigation request. The unprepared or loopback
root remains the public shell. The prepared HTTPS root and `/sign-in` display a workspace only after fresh
principal admission; `/activate` is a separate invitation-only frontend path.

The [route source](../../config/routes/01-account.php) registers these operations. Responses use Common's JSend
format, `Content-Type: application/json`, `Cache-Control: no-store` and a bounded `X-Correlation-ID`. Method failures
retain `Allow`; deliberate authentication failures return a generic `401` and `WWW-Authenticate: Bearer`.
The shell and account API use a same-origin Content Security Policy for scripts, styles and connections; it
blocks native form submissions and framing. The response also disables selected browser features and isolates
same-origin browsing and resource access. This local policy does not set HSTS.

| Method and path | Admitted input | Success `data` and effects |
| --- | --- | --- |
| `GET /api/v1/auth/csrf` | Canonical preview; optional existing nonce cookie | `{proof, expires_at}`; sets a nonce cookie if absent. This proof is not authentication. |
| `GET /api/v1/validations/{form}` | Only `login` and `invitation_activation` | `{schema_version, revision, form_name, fields}`; no delivery, token, or server-only fields. Unknown forms return `404`. |
| `POST /api/v1/auth/activate` | `{user_id, credential, password, password_confirmation}` | `{access_token, issued_at, expires_at}`; consumes the invitation, activates the User and creates a session in one transaction. |
| `POST /api/v1/auth/login` | `{email, password, remember}`; `remember` is Boolean | Same access-token projection and a new refresh cookie. Wrong credentials and per-address throttling use the same refusal. |
| `POST /api/v1/auth/refresh` | `{}` and the current refresh cookie | Same access-token projection and rotated refresh cookie. A concurrent refresh can return `409` without new credentials. |
| `POST /api/v1/auth/logout` | `{}` and the current refresh cookie | `null`; revokes that session and clears its cookies, without signing out other server sessions. |
| `GET /api/v1/me` | `Authorization: Bearer <access JWT>` | `{user_id, email, roles, permissions}` from live persisted authority. The first Role has no permission catalog in this slice. |

POST requires an exact same-origin `Origin`, JSON with the declared fields and scalar types, the current nonce
cookie and a matching `X-CSRF-Proof`. Invalid admission has no access to the mutation. Invalid shape, unsupported
media and oversized bodies use safe `400`, `415` and `413`; Origin/CSRF denial uses `403`. Endpoint budgets use
`429`; unavailable admission uses a safe `503`. Safe failures never include submitted data or diagnostics.

Access JWTs live in browser memory and expire after 15 minutes. Refresh and nonce cookies are host-only,
Secure, HttpOnly and SameSite=Strict at `/api/v1/auth`. The nonce is replaced on activation or login and its proof
expires after 15 minutes. Refresh rotates the refresh credential, preserves the nonce, and retains only one-way
used digests. Ordinary sessions are bounded by one day idle/two days absolute; remembered sessions by 30 days
idle/one year absolute. The package allows a five-second latest-credential contention window; stale replay outside
that policy can revoke the affected session family, but never authorizes another rotation. After sign-out, an old access
token cannot read the principal because `/me` checks live authority.

## Locked PHP contracts

[Composer's lock](../../composer.lock) selects Common **v1.5.1** (`c73690164a9f112dbf14d774c56a7c01519b88aa`)
and AccessControl **v0.11.0** (`6258682512e2c8d76a3fa655dd633167bd8f55b6`). Slim uses Common's configured
bus, transactional port, password/JWT adapters and safe HTTP policy; AccessControl supplies the aggregate transitions,
activation delivery worker, synchronous `UserAuthentication`, `SessionLifecycle`, `TokenIssuer` and repository
constraints. JWT signature verification alone is not admission: Slim checks access type, lifetime and live User,
session and Role state. The [AccessControl integration guide](https://github.com/johnnickell/fight-access-control/blob/v0.11.0/docs/user-authentication.md)
describes the coupled write and replay contracts. The first-access stores deliberately do not implement broader
User/Role management or durable audit, nor depend on internal principal-resolution classes. They must not be
substituted for future administration adapters without qualifying the added contracts.

Unit tests use development-only `mikey179/vfsstream` **v1.6.12** for virtual files and test doubles for database
calls, temporary-file allocation, real paths and hard links. These tests check how Slim responds to failures. The
real SQLite and filesystem integration tests remain responsible for migration, transactions and publication.
