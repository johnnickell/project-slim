# Configure accounts and invite the first administrator

First-admin setup, activation and sign-in are normal Slim capabilities. The application reads process settings;
there is no environment-name switch for the CLI or routes. Use the same values for preparation, the invitation
CLI and HTTP. Account transport requires the exact configured HTTPS origin. Operations that use the account
database require a working, migrated database. Seeing the account shell or receiving a CSRF proof does not
show that the database can open, that its schema matches, or that the user is authenticated.

| Setting | Required behavior and precedence |
| --- | --- |
| `DATABASE_URL` | Required for accounts. Use `sqlite:////absolute/path/to/account.sqlite` (`pdo_sqlite`); no account-specific override or fallback. An unset value leaves accounts unprepared; empty, relative, in-memory, non-SQLite, authority-bearing, encoded and query/fragment forms are not accepted. Use a dedicated regular file on durable writable storage. The separate generic starter connection's unset in-memory fallback is not used for accounts. |
| `ACCOUNT_PRIVATE_DIR` | Absolute directory for the prepared origin, generated keys and separate `admission.sqlite`. When unset only, it defaults to `var/account` under the runtime project root. It does not select your account database or mail capture. Do not point `DATABASE_URL` at the admission file. |
| `ACCOUNT_MAIL_CAPTURE_DIR` | Opts into private file capture at this absolute directory. Leave `MAILER_DSN` unset. There is no default mailbox or automatic fallback. |
| `MAILER_DSN` and `ACCOUNT_MAIL_FROM` | To use the existing Common/Symfony mail transport for invitations, set one `smtp://` or `smtps://` DSN and one valid sender mailbox. Leave `ACCOUNT_MAIL_CAPTURE_DIR` unset. Empty, null, composite and conflicting transport choices fail; sending failures are not delivery success. |

Inject these settings into both PHP entry points. The local Compose `web` service forwards them into the running
container and `./bin/exec` uses that container's values. Export settings before start or reconfigure the selected
service if they change; exporting before `./bin/exec` alone cannot change a running container. Paths in Compose
are container paths. This account setup does not install an application dotenv loader. Never print a configured
URL or mail DSN to diagnose a failure. MySQL, other drivers and deployment are not qualified by this slice.

## Local HTTPS and private capture

Use the checkout's own [isolated HTTPS preview](LOCAL_TOOLING.md#local-qa-and-shared-https). These commands
assume the checkout's dependencies, domain and TLS trust are already prepared. They do not enroll anything.
From the selected worktree, explicitly choose the checkout database and file sink (or change both paths to use
other disposable resources mounted in the same checkout):

```sh
export DATABASE_URL=sqlite:////app/var/account/account.sqlite
export ACCOUNT_PRIVATE_DIR=/app/var/account
export ACCOUNT_MAIL_CAPTURE_DIR=/app/var/account/mail
unset MAILER_DSN ACCOUNT_MAIL_FROM
./bin/up --worktree "$PWD"
./bin/exec php scripts/prepare-account.php https://your-exact-preview-host
./bin/exec php scripts/invite-first-admin.php first-admin@example.test
```

Replace the example origin with the exact lowercase HTTPS origin of this runtime, without a trailing slash.
Use a synthetic address. Preparation is repeatable on the same origin. Before writing settings or migrating,
it rejects database entries that are symlinks (including dangling links), nonregular files, or aliases of each
other. It reports success only after confirming that both SQLite files exist and have distinct file identities.
Create any other SQLite parent directory first with private permissions.
The local `var/` tree is ignored. Keep its private settings, keys and mail out of logs, screenshots, traces and
version control. Access-token, CSRF and admission keys use separate derivation labels; none uses `APP_HMAC_SECRET`.
Settings and file mail are published atomically without replacement. Slim refuses to write private contents if the
temporary file is outside the selected directory.

Open the invitation from the one captured `.eml` in the configured sink. Do not print or
paste the link into a terminal or a shared log. Choose a synthetic password (12–128 Unicode code points), confirm it,
then continue to the Project Slim workspace. Sign out and use `/sign-in` to sign in again. Reload restores a usable
session. Browser restart is supported only when “Keep me signed in on this device” is selected and the server session
has not expired.

The CLI atomically saves the managed administrator Role, its pending User with that Role, the one-time setup claim,
and the invitation with durable delivery state. The trusted Common command bus dispatches the package's delivery
worker only after commit. If delivery fails, fix its configuration or availability and rerun with the same
canonical address when delivery is due. It recovers the existing delivery rather than replacing keys, granting
another Role, or issuing another invitation. File capture is idempotent for the same delivery ID and message;
SMTP acceptance does not prove inbox delivery, and an ambiguous SMTP failure can result in the same link arriving
twice. A different address is refused. An expired or consumed invitation cannot activate an account; there is no
public registration, resend, recovery or ongoing administration in this slice.

## Request and persistence boundaries

```text
Preparation -> check both SQLite paths -> create settings and migrate -> verify two distinct regular files
DATABASE_URL -> configured account SQLite file <- preparation, CLI and HTTP
ACCOUNT_PRIVATE_DIR -> private origin and keys + independently committed admission file

Trusted CLI -> InviteFirstAdmin (Slim Application) -> fenced account transaction
  New claim: Role + User + private ActivationGrant + singleton claim commit together
  Same address: reuse existing grant; different address: refuse without issuance
  After commit, when due: CommandBus -> AccessControl worker -> configured delivery provider
    Either private .eml capture or Common mail transport; no implicit fallback

Trusted HTTPS -> Slim browser policy and exact transport -> safe Common failure boundary
  -> Slim error translation -> same-origin policy -> router
  -> matched input -> CSRF/admission guard -> named Action
  -> AccessControl authentication/session service -> shared account transaction
  -> Slim Responder -> no-store JSON + scoped cookies (safe failures get the browser policy too)

Refresh: recent stale -> 409, no credential or session change
         terminal stale -> 401, cookie clearing and containment of only the affected family
GET /me: signed claims + live SQLite snapshot of User, session and Role -> safe view or 401
```

This view describes [preparation](../../scripts/prepare-account.php), the [invitation CLI](../../scripts/invite-first-admin.php), [Application use case](../../src/Application/Account/InviteFirstAdmin.php),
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
browser history. The server never receives the mail fragment in a navigation request. Loopback HTTP readiness does
not load account settings. If account transport admission rejects the configured settings or storage paths, the HTTPS
root remains public, `/activate` and `/sign-in` return `404`, and the account API returns a safe, no-store `403`.

The transport checks can accept a selected file that later fails to open or does not have the required schema.
The shell can enable account boot, and `GET /api/v1/auth/csrf` can issue a proof without opening the account database.
Neither shows that storage is ready or that a user is authenticated. Storage-dependent operations still use the
selected database and never fall back to another store. The HTTPS root and `/sign-in` display the signed-in workspace
only after a fresh principal check; `/activate` is an invitation-only path.

The [route source](../../config/routes/01-account.php) registers these operations without an environment-name condition. Responses use Common's JSend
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
