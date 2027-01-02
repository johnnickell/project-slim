# Configure local accounts and manage passwords and sessions

Super Admin bootstrap, activation, sign-in, password management and own-session management are normal Slim
capabilities. Configure the same backing services for preparation, the account console and HTTP. Account transport requires the exact configured HTTPS origin. Operations that use the account
database require a working, prepared database. A CSRF proof does not authenticate the user.

| Setting | Required behavior and precedence |
| --- | --- |
| `DATABASE_URL` | Required for accounts. Use `postgresql://user:password@host:5432/database` (`postgres://` also works). Percent-encode reserved characters in credentials. Only an optional `sslmode=disable`, `require`, `verify-ca`, or `verify-full` query is allowed. Use `verify-full` for a remote trusted TLS endpoint. No other driver, account-specific override or fallback. |
| `ACCOUNT_PRIVATE_DIR` | Absolute directory for the prepared origin and keys. When unset only, it defaults to `var/account` under the runtime project root. It does not select the database or mail capture. |
| `ACCOUNT_MAIL_CAPTURE_DIR` | Opts into private file capture at this absolute directory. Leave `MAILER_DSN` unset. There is no default mailbox or automatic fallback. |
| `MAILER_DSN` and `ACCOUNT_MAIL_FROM` | To use the existing Common/Symfony mail transport for invitations, set one `smtp://` or `smtps://` DSN and one valid sender mailbox. Leave `ACCOUNT_MAIL_CAPTURE_DIR` unset. Empty, null, composite and conflicting transport choices fail; sending failures are not delivery success. |

Inject these settings into both PHP entry points. The local Compose `web` service forwards them into the running
container and `./bin/exec` uses that container's values. Export settings before start or reconfigure the selected
service if they change; exporting before `./bin/exec` alone cannot change a running container. Paths in Compose
are container paths. This account setup does not install an application dotenv loader. Never print a configured
URL or mail DSN to diagnose a failure. MySQL, other drivers and deployment are not qualified by this slice.

## First Super Admin setup

The local console uses AccessControl's [atomic bootstrap operation](https://github.com/johnnickell/fight-access-control/blob/eef8126801a07964c0da89761d4846fb0c68031e/docs/super-admin-bootstrap.md).
From the root of an already prepared installation, run:

```sh
./bin/console access:bootstrap:admin admin@example.com --confirm
```

Use the intended mailbox and give `--confirm` once. The console needs no other arguments, bootstrap switches or
files. It uses the installation's configured account resources and System actor. Run it only on a fresh PostgreSQL
installation with a verified history. Any existing User closes setup, regardless of Role or status, and is never promoted.
A permanent setup record or unfinished setup attempt keeps setup closed even when no Users remain. There is no HTTP
or remote setup and no conversion of unfinished legacy attempts. Follow the [restore hold](#adopt-an-existing-postgresql-store)
if the store's history is uncertain.

## Local HTTPS and private capture

This is optional preparation for a private local preview, not part of the bootstrap invocation.

Use the checkout's own [isolated HTTPS preview](LOCAL_TOOLING.md#local-qa-and-shared-https). These commands
assume the checkout's dependencies, domain and TLS trust are already prepared. They do not enroll anything.
From the selected worktree, choose a private disposable password. On first setup only, save it under the
checkout's ignored `var/` so a restart can reuse it:

```sh
(umask 077; mkdir -p var; set -C; openssl rand -hex 24 > var/local-postgres-password)
```

Read the same value each time you start this checkout. The optional `postgres` service uses a checkout-owned
volume and publishes no host port. The test suite uses the separate `postgres_test` service with disposable
in-memory storage; it never uses `DATABASE_URL`.

```sh
IFS= read -r PROJECT_SLIM_POSTGRES_PASSWORD < var/local-postgres-password
export PROJECT_SLIM_POSTGRES_PASSWORD
export DATABASE_URL="postgresql://slim_account:${PROJECT_SLIM_POSTGRES_PASSWORD}@postgres:5432/slim_account?sslmode=disable"
export ACCOUNT_PRIVATE_DIR=/app/var/account
export ACCOUNT_MAIL_CAPTURE_DIR=/app/var/account/mail
unset MAILER_DSN ACCOUNT_MAIL_FROM
```

For this selected checkout, add `COMPOSE_PROFILES=local-account` to its private Compose `.env` before the
owning `up`. The project command reads that file; it does not use an ambient `COMPOSE_PROFILES` override.
On a TASK, set `PROJECT_SLIM_TASK` to the assigned ID for the application commands below. Start the checkout
using its [owning command](LOCAL_TOOLING.md#adopted-task-model), then use the exact HTTPS origin it returned:

```sh
./bin/exec php scripts/prepare-account.php https://your-exact-preview-host
```

Replace the example with the returned lowercase HTTPS origin, without a trailing slash. If `up` does not
return the selected HTTPS URL, diagnose the missing prerequisite rather than retrying through native Compose
on that managed runtime.
Use a synthetic address. Preparation applies Slim's versioned Doctrine migrations to an empty PostgreSQL schema.
Repeat the same command for a store that already has matching Doctrine history; it does not replace existing data.
For a store prepared by an older Slim checkout, use [baseline adoption](#adopt-an-existing-postgresql-store).
Do not prepare a destination intended for a SQLite import first.
The local `var/` tree is ignored. Keep its private settings, keys and mail out of logs, screenshots, traces and
version control. Access-token, CSRF and admission keys use separate derivation labels; none uses `APP_HMAC_SECRET`.
Settings and file mail are published atomically without replacement. Slim refuses to write private contents if the
temporary file is outside the selected directory.

Once prepared, run the same bootstrap command inside the local `web` service. `./bin/exec` selects the service;
it is not part of bootstrap's input. Use a synthetic mailbox here:

```sh
./bin/exec ./bin/console access:bootstrap:admin admin@example.test --confirm
```

Save the **Bootstrap User ID** printed by the command. Then inspect the pending account and deliver its exact
invitation. Replace `USER_ID` with the saved ID and `DELIVERY_ID` with the one printed by inspection:

```sh
./bin/exec ./bin/console access:bootstrap:invitation USER_ID
./bin/exec ./bin/console access:bootstrap:deliver DELIVERY_ID --confirm
./bin/exec ./bin/console access:bootstrap:invitation USER_ID
```

Open the invitation from the one captured `.eml` in the configured sink. Do not print or
paste the link into a terminal or a shared log. Choose a synthetic password (12–128 Unicode code points), confirm it,
then continue to the Project Slim workspace. Sign out and use `/sign-in` to sign in again. Reload restores a usable
session. Browser restart is supported only when “Keep me signed in on this device” is selected and the server session
has not expired.

Setup commits both managed Role assignments, the pending User, a seven-day activation grant and the permanent
setup record together. A success message confirms only the pending account. Delivery is separate and only starts
after commit. SMTP acceptance does not prove inbox delivery; an uncertain SMTP response can result in duplicate mail.

### Recover the invitation

Use the original User ID and inspect the current invitation before acting. Never run setup again to recover delivery,
even for the same address. A different address cannot claim the installation or replace the original invitation.
If setup may have committed, retain the printed ID and inspect it before retrying. Inspection reads current User and
invitation state, not a historical receipt; a missing account, missing invitation or read failure does not prove rollback.

- For a pending delivery that is due, use `access:bootstrap:deliver DELIVERY_ID --confirm`.
- For a recorded retryable failure, fix the cause, then use
  `access:bootstrap:invitation USER_ID retry DELIVERY_ID --confirm` to make that unexpired invitation due. Inspect it
  and run `deliver` for the same ID.
- For a recorded permanent failure before expiry, use `access:bootstrap:invitation USER_ID resend DELIVERY_ID --confirm`
  to replace that invitation. Inspect and use the new delivery ID. It gets its own seven-day lifetime; the original User,
  address and Roles do not change.

Run these commands with `./bin/console` in the prepared runtime, or prefix it with `./bin/exec` for the local service. A stale ID is refused, never silently retargeted.
If a command's outcome is uncertain, inspect again before taking another action. If the invitation has expired,
stop and escalate for an authorized recovery decision. Do not reopen bootstrap, edit the address or clear its record.

To reset an active account's password, open **Forgot your password?** on the sign-in page. With private capture
configured, open the new `.eml` in the same sink used for invitations. Never copy its link to logs or command
arguments. The link expires after one hour and only the latest eligible generation can be used. A successful
reset does not sign you in. Use the new password on `/sign-in`. From the signed-in workspace choose **Change
password** to change your own password. Either success retires all active sessions for that account.

New bootstrap accounts receive explicit own-session grants in the same transaction as setup. Other users do not
inherit them from a role name. Only file capture handles reset mail; SMTP remains invitation-only.
A reset acknowledgment does not mean mail arrived. The delivery worker records capture outcomes on the committed
record. If delivery dispatch fails after issuance commits, the acknowledgment stays the same and does not mark mail
as sent. If no mail appears, correct local setup and request a fresh link. This starter does not run a retry worker.

Choose **Active sessions** in the signed-in workspace to review usable sign-ins and identify the current session.
Confirm **Revoke session** on another row to end just that sign-in. Reloading the list shows committed state;
a stale target or an unconfirmed write never implies success. Use **Sign out** for the current session. Another
browser is refused on its next protected request or refresh; there is no cross-device push. Slim does not collect
browser or device hints in this slice, so those labels read Unknown.

## Adopt an existing PostgreSQL store

Stop account writers and other schema changes. Verify `DATABASE_URL` selects the intended dedicated PostgreSQL 17
store with one target schema on its search path. Take a restorable backup of the store and keep its original
private settings and HTTPS origin. Then, from the selected checkout, run:

```sh
./bin/exec php scripts/prepare-account.php https://your-original-origin --baseline
```

Use `--baseline` only for a shipped PostgreSQL account schema **without** Doctrine history. Slim
compares the live tables, columns, constraints, indexes, sequences, functions and triggers with the shipped version.
It refuses unexpected drift, even if the version marker matches. It stamps the verified prefix in
`doctrine_migration_versions` and runs only pending migrations, if any. A version 8 store receives history only.
Adopted rows have no execution time; the command did not run their DDL. Existing User, Role, grant and session rows
and effective permissions are preserved. In particular, adoption does not fill in missing first-admin grants.

An ordinary migration error rolls back schema and history together. The command reports a safe diagnostic without
printing SQL, row values or credentials. On drift or failure, keep the store and backup, investigate privately,
and test the correction using a copy. Do not bypass the check, edit the history table, or retry an interrupted
command until you have inspected the marker and history and know whether it committed. Account startup only reads
the supported marker and history; it never installs, upgrades or stamps a store.

No down migration is supported. To recover from a **committed** change, use a reviewed forward repair that preserves
later writes, or restore the verified pre-change backup into a separate target and verify it with the matching older
Slim checkout before switching. Reconcile any post-backup writes before switching. Keep the current store until the
recovery is verified. Once marked invitations or bootstrap records may exist, the previous lock and application
cannot safely enforce that state. If a restore cannot establish whether it retained permanent bootstrap closure,
keep account writers stopped and do not run bootstrap. A backup that omits later commits can look like a fresh store;
the console cannot infer the missing history. Reconcile the original record and delivered effects before resuming.
Never reopen bootstrap by restoring an earlier backup over later writes. These steps cover local preparation, not a
production cutover plan.

The [shared PostgreSQL migration registry](../../src/Adapter/Persistence/Migration/PostgresMigrations.php)
lists Slim’s migration classes. Doctrine records fully qualified class names in history. Keep those names stable
once released.

The [catalog query](../../migrations/postgresql-structure.sql) normalizes object definitions, not data, ownership,
ACLs or created object IDs. For a new version, compare the query's output on a disposable PostgreSQL 17 store to that
version's reviewed DDL, then record the SHA-256 of each exact `structure` field by category in the
[baseline fingerprints](../../migrations/postgresql-structure.json). Do not refresh a released fingerprint to make a
drifted installation pass. Verify adoption and rollback on disposable stores before changing the baseline contract.

## Import the shipped SQLite store

1. Stop legacy account and admission writers. Take standalone snapshots of the shipped **version 3** account
   database and its `admission.sqlite` using SQLite's normal backup facility. Keep the originals, snapshots and
   private `settings.json` unchanged and private. If the account database predates version 3, upgrade a backup
   with the prior Slim checkout first. Do not import live databases or files with `-wal`, `-shm` or `-journal`
   sidecars.
2. Keep the original account HTTPS origin and private settings (including both keys). The keys retain JWT,
   delivery and admission continuity; changing the hostname would also strand existing browser cookies and links.
   Configure `DATABASE_URL` for a dedicated, **unprepared** PostgreSQL destination, without starting traffic to
   it. The account schema and data are not visible until commit.
3. With both snapshots mounted privately, run:

   ```sh
   ./bin/exec php scripts/prepare-account.php https://your-original-origin \
     --import-sqlite /app/var/import/account.snapshot /app/var/import/admission.snapshot
   ```

   The import reads the sources without writing to them. It preserves IDs, explicit grants, pending delivery,
   refresh history and admission attempts; existing credential lifetimes do not change. Its existing first-admin
   compatibility backfill remains specific to SQLite import. Schema, imported rows and Doctrine history commit together. It refuses an already
   prepared destination rather than merging or overwriting accounts. Verify the destination before routing
   traffic or making new writes.
4. On a failed import, leave the original service and backups intact. The PostgreSQL transaction rolls back
   schema and data together. Fix the stated prerequisites and retry against the unprepared destination. If the
   command was interrupted after a possible commit, verify destination state first; do not drop a prepared store
   or copy further data over it. Operating a production cutover or merging diverging writes is outside this guide.

## Request and persistence boundaries

Account writes allow up to five seconds to acquire a database lock. A timeout rolls back the account transaction;
no account write is reported as successful. Admission uses a separate connection and keeps its one-second lock wait.

```text
Preparation -> PostgreSQL transaction -> verify structure -> apply pending Doctrine migrations -> commit
Baseline -> same transaction -> verify existing structure -> record verified versions -> apply pending versions -> commit
Preparation with import -> LegacySqliteImport -> SqliteSnapshot opens and checks both sources read-only
  -> check account snapshot version -> PostgreSQL transaction -> migrate and copy rows -> commit
  Snapshot rejection stops before the PostgreSQL transaction.
DATABASE_URL -> configured PostgreSQL database <- preparation, CLI and HTTP
                shared account connection for repositories; separate connection commits admission attempts
ACCOUNT_PRIVATE_DIR -> private origin and keys

Trusted CLI -> synchronous CommandBus -> BootstrapSuperAdmin -> fenced account transaction
  Both managed Roles + pending User + marked ActivationGrant + permanent record commit together
  Local status and recovery: original User ID and exact invitation generation
  After commit, when due: CommandBus -> AccessControl worker -> configured delivery provider
    Either private .eml capture or Common mail transport; no implicit fallback

Trusted HTTPS -> Slim browser policy and exact transport -> safe Common failure boundary
  -> Slim error translation -> same-origin policy -> router
  -> matched Action's JSON validation -> CSRF/admission guard -> named Action
  -> AccessControl authentication/session service -> shared account transaction
  -> Slim Responder -> no-store JSON + scoped cookies (safe failures get the browser policy too)

Refresh: recent stale -> 409, no credential or session change
         terminal stale -> 401, cookie clearing and containment of only the affected family
Reset request: fenced grant issuance or replacement -> commit -> delivery worker -> private capture
               Delivery dispatch failure does not change the acknowledgment or set a delivery outcome
Reset completion: consumes the current grant, changes account authority and revokes active sessions -> commit
Self change: live Bearer authority rechecked inside writer fence -> password change, reset cancellation and revocation -> commit
GET /me: signed claims + live PostgreSQL snapshot of User, session, Role and explicit grants -> safe view or 401
Own sessions: matched Action's declared permission + live PostgreSQL principal snapshot -> input -> Action
  GET /me/sessions: QueryBus -> safe page from AccessControl views
  DELETE /me/sessions/{sessionId}: CommandBus -> PostgreSQL writer fence
    -> AccessControl checks target usability, ownership and current-session exclusion -> commit -> safe response
Catalog reads (arrows show request order):
  1. AccountActionSecurity -> resolve live PostgreSQL principal and check the matched Action's grants
  2. Catalog Action -> validate bounded input -> dispatch directly through the private in-process QueryBus
  3. Roles and Permissions -> QueryBus -> package GetRoleById handler for Role detail,
       PostgresCatalogReads for the other reads -> CatalogResponder -> no-store JSON
     Users -> QueryBus -> package ListUsers/GetUserById handlers -> PostgresUsers -> safe User views
       -> Action resolves each distinct assigned Role via QueryBus -> package GetRoleById handler
       -> PostgresRoleRepository -> safe Role views -> UserDirectoryResponder -> no-store JSON
     An absent User is not found; a missing assigned Role is a safe server error.
  Denial at admission stops before input mapping and dispatch.
```

Arrows show runtime order. [Account preparation](../../scripts/prepare-account.php) uses
[LegacySqliteImport](../../src/Adapter/Persistence/Account/LegacySqliteImport.php) for imports and
[SqliteSnapshot](../../src/Adapter/Persistence/Account/SqliteSnapshot.php) for path checks, read-only opening and integrity checks.
This view also describes the [bootstrap CLI](../../bin/console), [package composition](../../config/application/account-bootstrap.php),
[PostgreSQL transaction](../../src/Adapter/Persistence/Account/PostgresAccountUnitOfWork.php),
[Slim pipeline](../../config/middleware.php), [browser policy](../../src/Adapter/Http/Account/AccountApiBoundary.php),
[refresh Action](../../src/Adapter/Http/Api/V1/Auth/RefreshAction.php),
[change Action](../../src/Adapter/Http/Api/V1/Auth/ChangePasswordAction.php),
[matched JSON validation](../../src/Adapter/Http/Account/AccountInput.php),
[public validation schema](../../src/Adapter/Http/Api/V1/Validation/ValidationAction.php) from the same Action rules,
[password composition](../../config/application/account-passwords.php),
[recovery storage](../../src/Adapter/Persistence/Account/PostgresPasswordResetGrants.php),
[live principal reader](../../src/Adapter/Persistence/Account/CurrentAccountPrincipal.php),
[protected Action admission](../../src/Adapter/Http/Account/AccountActionSecurity.php),
and [shared-bus session registration](../../config/application/account-owned-sessions.php). The shared bus registers
AccessControl's `ListUsers` and `GetUserById` handlers in [Users composition](../../config/application/account-users.php)
and its `GetRoleById` handler in [Roles and Permissions composition](../../config/application/account-catalog.php).
Each package handler depends on its repository contract. [PostgresUsers](../../src/Adapter/Persistence/Account/PostgresUsers.php)
hydrates Users and reads the ordered page and total in one statement. The Users Actions resolve only assigned Roles,
not the catalog. Role labels can reflect a later commit than the User read and are not authority. The
[Users responder](../../src/Adapter/Http/Responder/Api/V1/UserDirectoryResponder.php) maps safe fields without reading data.
This is a source trace, not an observation of live HTTPS ingress or browser behavior.

The existing private Compose TLS gateway validates Host and SNI and connects to a Unix socket; its checkout relay
is the network peer seen by the local PHP service. Slim accepts that single named relay's address on this isolated
network, or a trusted server's direct HTTPS indication. It never promotes `Forwarded` headers or accepts the
loopback HTTP readiness path as account transport. Preview TLS validation does not qualify production ingress or
an arbitrary proxy. The account database's separate admission connection commits independently of credential verification:
five login attempts per canonical address and 300 admitted submissions per operation per 15 minutes. It stores
purpose-keyed digests, not addresses. Do not treat relay peers as production client addresses.

## Browser API v1

The HTTPS shell adds `data-account-schema="2"` at the root. [Slim's client](../../client/src/main.tsx) consumes the
released `@fight-systems/react-foundation` **0.4.0** public `/account`, `/controls` and `/styles.css` exports. Activation
intake uses the package's one-time fragment capture before theme or React setup and removes the fragment from
browser history. Reset completion uses the corresponding public `captureReset`/`takeReset` exports on
`/reset-password/complete` and also removes later fragments without reactivating the form. The server never
receives the mail fragment in a navigation request. Loopback HTTP readiness does
not load account settings. If account transport admission rejects the configured settings or database, the HTTPS
root stays public and non-root browser pages return `404`. The account API returns a safe, no-store `403`.
On a prepared origin, eligible HTML page requests share one shell. React chooses the view or shows a not-found
page; unmatched requests that prefer JSON still return JSend `404`. Internal page navigation does not recreate the
account session owner. Activation and reset-completion entry links still load a new document for credential intake.

Account transport checks that the configured database opens with the required schema. This only proves readiness
at the time of that check, not successful authentication. Operations never fall back to another store. The HTTPS
root and `/sign-in` display the signed-in workspace only after a fresh principal check; `/activate` is an
invitation-only path.

The [route source](../../config/routes/01-account.php) registers these operations without an environment-name condition. Responses use Common's JSend
format, `Content-Type: application/json`, `Cache-Control: no-store` and a bounded `X-Correlation-ID`. Method failures
retain `Allow`; deliberate authentication failures return a generic `401` and `WWW-Authenticate: Bearer`.
The shell and account API use a same-origin Content Security Policy for scripts, styles and connections; it
blocks native form submissions and framing. The response also disables selected browser features and isolates
same-origin browsing and resource access. This local policy does not set HSTS.

| Method and path | Admitted input | Success `data` and effects |
| --- | --- | --- |
| `GET /api/v1/auth/csrf` | Canonical preview; optional existing nonce cookie | `{proof, expires_at}`; sets a nonce cookie if absent. This proof is not authentication. |
| `GET /api/v1/validations/{form}` | `login`, `invitation_activation`, `password_reset_request`, `password_reset_completion`, `password_change` | `{schema_version, revision, form_name, fields}`; no delivery, token, or server-only fields. Unknown forms return `404`. |
| `POST /api/v1/auth/activate` | `{user_id, credential, password, password_confirmation}` | `{access_token, issued_at, expires_at}`; consumes the invitation, activates the User and creates a session in one transaction. |
| `POST /api/v1/auth/login` | `{email, password, remember}`; `remember` is Boolean | Same access-token projection and a new refresh cookie. Wrong credentials and per-address throttling use the same refusal. |
| `POST /api/v1/auth/refresh` | `{}` and the current refresh cookie | Same access-token projection and rotated refresh cookie. A concurrent refresh can return `409` without new credentials. |
| `POST /api/v1/auth/logout` | `{}` and the current refresh cookie | `null`; revokes that session and clears its cookies, without signing out other server sessions. |
| `POST /api/v1/auth/password-reset` | `{email}`, valid account email syntax | `{accepted: true}` for both known and unknown addresses; issues only for an eligible active account, with local post-commit capture. |
| `POST /api/v1/auth/password-reset/complete` | `{user_id, credential, password, password_confirmation}` from the reset journey; matching new password fields | `{completed: true}`; consumes the one-time grant, revokes active sessions and creates none. Malformed identifiers or credentials return `400`; well-formed but refused credentials, including consumed ones, return a generic `401`. |
| `POST /api/v1/auth/password/change` | Live `Authorization: Bearer <access JWT>` and `{current_password, password, password_confirmation}`; no target field | `{changed: true}`; changes the caller's password, cancels any outstanding reset, revokes active sessions and clears this browser's account cookies. A wrong current password returns a safe `400`; stale access returns `401`. |
| `GET /api/v1/me` | `Authorization: Bearer <access JWT>` | `{user_id, email, roles, permissions}` from live persisted authority. Reports explicit own-session, catalog-read and custom Role write grants; the role label is not authority. |
| `GET /api/v1/me/sessions` | Live Bearer with `READ_OWN_SESSIONS`; optional `page` (1–1000, default 1), `per_page` (1–100, default 25). No other or duplicate parameters. | `{page, per_page, total_pages, total_records, records}`; usable owned sessions ordered by creation time and ID ascending. Each row has `session_id`, `browser_family`, `device_class`, `created_at`, `last_activity_at`, `idle_expires_at`, `absolute_expires_at`, `remembered`, `current`. Timestamps use UTC and second precision. No owner, secret, digest, or internal revision is returned. |
| `DELETE /api/v1/me/sessions/{sessionId}` | Live Bearer with `DELETE_OWN_SESSIONS`, exact Origin, canonical UUID and `{}` JSON. | `null` after commit. A current target returns `409` with `data.intent` set to `use_logout`; absent, foreign or no longer usable targets return the same generic `409`. No cookies or credentials are returned. |

POSTs and the session DELETE require an exact same-origin `Origin` and JSON containing only the declared fields and scalar types.
Cookie and public-credential flows require the current nonce cookie and a matching `X-CSRF-Proof`, including
both reset endpoints. The locked client's change flow sends a Bearer token from browser memory; this route
requires that token and never uses a cookie as write authority. The own-session DELETE also uses only a live Bearer.
Neither operation needs a cookie-derived CSRF proof. For own-session routes, Slim checks the matched Action's
class-level permission against the current persisted principal before parsing inputs. A missing or stale Bearer
returns `401`; a live caller without the declared grant returns `403` without changing state. The Action uses
that request's admitted identity. The revocation transaction checks the target rather than repeating permission
admission: AccessControl refuses foreign, unusable and current sessions before writing.
The password change verifies the caller's current password and rechecks live session authority under the same
PostgreSQL writer fence as the mutation. Invalid admission has no access to the mutation. Invalid shape, unsupported
media and oversized bodies use safe `400`, `415` and `413`; Origin/CSRF denial uses `403`. Endpoint budgets use
`429`; unavailable admission uses a safe `503`. Safe failures never include submitted data or diagnostics.

Access JWTs live in browser memory and expire after 15 minutes. Refresh and nonce cookies are host-only,
Secure, HttpOnly and SameSite=Strict at `/api/v1/auth`. The nonce is replaced on activation or login and its proof
expires after 15 minutes. Refresh rotates the refresh credential, preserves the nonce, and retains only one-way
used digests. Ordinary sessions are bounded by one day idle/two days absolute; remembered sessions by 30 days
idle/one year absolute. The package allows a five-second latest-credential contention window; stale replay outside
that policy can revoke the affected session family, but never authorizes another rotation. After sign-out, an old access
token cannot read the principal because `/me` checks live authority.

## Catalog reads

The [Slim routes](../../config/routes/03-catalog.php) and [protected Action admission](../../src/Adapter/Http/Account/AccountActionSecurity.php)
check the live Bearer and every grant declared on the matched Action before validating list options or path IDs.
The Action sends the validated query directly to the existing QueryBus. The raw bus is trusted in-process infrastructure,
not an authenticated API; any other entry must establish its own authoritative admission before dispatch.
Neither a role label nor a refresh cookie admits the request. On a prepared HTTPS origin, missing or stale authority returns a generic `401` with
`WWW-Authenticate: Bearer`. A live caller missing a required grant gets a generic `403`. Neither denial includes
records or tells the caller whether a target exists. Responses are no-store JSend JSON, with the same safe error
and correlation headers as the other account operations.

| GET operation (route name) | Required grants | Successful `data` |
| --- | --- | --- |
| `/api/v1/users` (`api.v1.users.list`) | `READ_USERS` | Page of User records |
| `/api/v1/users/{userId}` (`api.v1.users.show`) | `READ_USERS` | One User record |
| `/api/v1/roles` (`api.v1.roles.list`) | `READ_ROLES` | Page of Role records |
| `/api/v1/roles/{roleId}` (`api.v1.roles.show`) | `READ_ROLES` | One Role record |
| `/api/v1/permissions` (`api.v1.permissions.list`) | `READ_PERMISSIONS` | Page of Permission records |
| `/api/v1/permissions/{permissionId}` (`api.v1.permissions.show`) | `READ_PERMISSIONS` | One Permission record |
| `/api/v1/roles/{roleId}/permissions` (`api.v1.roles.membership`) | Both | `{role_id, revision, permissions}`; safe Permission records ordered by ID or an empty list |

A Role record contains `{role_id, name, managed, revision}`. It never includes membership. A Permission record
contains `{permission_id, name, tier, managed}`. Detail and membership paths require a lowercase canonical UUID
and take no query fields. An invalid ID returns `400`; an authorized lookup for an absent target returns `404`.
Query strings on detail and membership requests are refused by the account input boundary with `403`.

Lists accept only `page` (1–1000, default 1), `per_page` (1–100, default 25), `sort` (`Name`, `ID`, `Created`,
default `Name`), and `order` (`asc`, `desc`, default `asc`). Duplicate, malformed, or unsupported fields return
`400`, including search or filter input. A page contains `{page, per_page, total_pages, total_records, records}`.
[PostgreSQL](../../src/Adapter/Persistence/Account/PostgresCatalogReads.php) orders the full installation catalog,
with ascending ID ties, before it selects the requested page. The page and its total come from one statement
snapshot. Out-of-range requests echo their requested page and return no records. An empty catalog reports zero
records and one total page. The Users role picker can call the locked package's `session.authorityCatalog.roles()`
with these options. It needs `READ_ROLES`, not permission to create or edit roles.

Open **Roles** (`/roles`) or **Permissions** (`/permissions`) in Slim navigation. The shared pages restore page,
size and sort from the URL and preserve unrelated host options. They do not search or filter. A new query or lost
authority retires the previous rows. Authority is checked on requests and through the session lifecycle, not through
realtime delivery. **Permissions** is read-only; **Roles** uses the shared editor described below.

### Users directory

`/users` and `/users/{userId}` use the pinned package's read-only Users screen. List and detail links carry the
same page, size and sort in the URL and keep unrelated host query options. Browser navigation does not replace
the session owner. A new query or an authority change clears old rows. No invitation or administration controls
are available in this slice.

A User record is `{user_id, email, state, roles, created_at, updated_at}`. The email is canonical and timestamps
are UTC to the second. `roles` contains the current assignment as `{name, managed}`. Credentials, revisions,
role identifiers, session data and grants are not included. `READ_USERS` admits the entire installation directory;
reading the role labels does not require `READ_ROLES` or grant access to Role definitions. Labels are for display only
and may reflect a later commit than the User read. A missing assigned Role returns a generic server error.

Users list accepts the same bounded page and size as Roles, only `ID` or `Created` (default `Created`), and
`asc` or `desc` (default `asc`). `Name`, search, filters and other or duplicate fields are refused. The same
snapshot supplies the total and the rows ordered before paging. Created ties use ascending ID in either direction.
The [list](../../src/Adapter/Http/Api/V1/User/ListUsersAction.php), [detail](../../src/Adapter/Http/Api/V1/User/GetUserAction.php)
and [response](../../src/Adapter/Http/Responder/Api/V1/UserDirectoryResponder.php) declare the API metadata.

The [directory migration](../../migrations/postgresql-users-directory.sql) registers `READ_USERS`. The
[bootstrap migration](../../migrations/postgresql-bootstrap.sql) preserves that direct grant for new bootstrap
accounts. Neither grants `READ_USERS` to existing PostgreSQL accounts.
Direct grants are not Role membership and do not appear in the membership response.

## Ordinary invitations

`POST /api/v1/invitations` accepts a same-origin JSON object with only `email`. The current Bearer principal must
have the explicit `INVITE_USERS` grant (`account_invitation_grant` for the exact User ID); migrations and bootstrap
assign it to no one. Neither a refresh cookie nor either managed Role grants admission. Provisioning the grant is
an independent operator decision, not an API operation. The configured managed `ROLE_USER` definition must already
exist, as it does after native bootstrap. Legacy stores without that definition cannot issue invitations; do not
rerun bootstrap or infer eligibility from a legacy Role name.

JSend `202` reports recorded intake with `data.user_id`, not mail receipt. `409` refuses a claimed address or state
conflict. If intake cannot be confirmed, JSend `503` includes the original `data.user_id`; do not retry issuance.
An independently authorized operator must inspect that exact record through restricted storage access. This route
grants no inspection, retry, resend, directory or Role administration access.

### Ordinary invitation runtime flow

![Ordinary invitation runtime flow: live admission and one issuance command, fenced commit, then configured delivery and confirmed intake. An unconfirmed outcome returns the original ID without replay.](http-api/ordinary-invitation-flow.png)

[Editable SVG](http-api/ordinary-invitation-flow.svg). From `docs/engineering/http-api`, render with
`sips -s format png ordinary-invitation-flow.svg --out ordinary-invitation-flow.png`.
This source trace describes existing implementation `2993d746e91e9af4fc10e6eca67bf6b8572feb27`.
Numbers show runtime order, not static dependencies. Only ordinary issuance is shown; global transport, activation
and bootstrap recovery are outside the view.

| Step | Source trace |
| --- | --- |
| 1. Match → admit → validate | [Invitation route](../../config/routes/04-invitations.php) adds `AccountActionSecurity` last so it runs first. [`process()`](../../src/Adapter/Http/Account/AccountActionSecurity.php) uses the [live principal](../../src/Adapter/Persistence/Account/CurrentAccountPrincipal.php) and the matched Action’s `INVITE_USERS` declaration before [`AccountInput::process()`](../../src/Adapter/Http/Account/AccountInput.php) reads bounded JSON against the Action’s rules. |
| 2. Dispatch → bind → route | [`IssueInvitationAction::handle()`](../../src/Adapter/Http/Api/V1/Invitation/IssueInvitationAction.php) allocates the User ID and dispatches `InvitePendingUser` once with the admitted actor. [Common bus wiring](../../config/common/command.php) routes indirectly through `CommandPipeline` and `RoutingCommandBus`. [Invitation composition](../../config/application/account-invitations.php) adds [`PostgresInvitationAdmission::process()`](../../src/Adapter/Persistence/Account/PostgresInvitationAdmission.php) to bind the actor from the actual command while forwarding the original message to the registered handler. |
| 3. Fence → write → commit | [`PostgresAccountUnitOfWork::commitTransactional()`](../../src/Adapter/Persistence/Account/PostgresAccountUnitOfWork.php) wraps [Common’s DBAL transaction](https://github.com/johnnickell/fight-common/blob/7c13915cdd69eec4224d43891fee9eed09033e46/src/Adapter/Persistence/Doctrine/DbalTransactionalUnitOfWork.php). Before package writes, it takes the writer fence on the same connection and calls `admit()` to recheck the active command actor and lock that User’s explicit grant. AccessControl’s [`InvitePendingUserHandler::handle()`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/User/CommandHandler/InvitePendingUserHandler.php) resolves managed `ROLE_USER`, uses the [Role-reference check](../../src/Adapter/Persistence/Account/PostgresUsers.php) in `addWithRoleAssignments()`, then adds the activation grant with queued delivery and the `USER_INVITED` audit. [Account composition](../../config/application/account.php) shares the Doctrine Database Abstraction Layer (DBAL) connection for these stores. |
| 4. Commit → event → delivery | The handler emits `UserInvited` only after commit returns. [Invitation composition](../../config/application/account-invitations.php) registers the callback on Common’s [synchronous event dispatcher](../../config/common/event.php). [`InvitationDeliverySubscriber::onUserInvited()`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/ActivationGrant/EventSubscriber/InvitationDeliverySubscriber.php) dispatches the distinct `DeliverUserInvitation` command. [Account composition](../../config/application/account.php) routes it to [`DeliverUserInvitationHandler`](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/src/Application/AccessControl/ActivationGrant/CommandHandler/DeliverUserInvitationHandler.php), which claims the exact delivery, invokes configured [`InvitationMail`](../../src/Adapter/Mail/Account/InvitationMail.php) outside the claim transaction, and records its outcome separately. |
| 5. Result or uncertainty | [`InvitationResponder::respond()`](../../src/Adapter/Http/Responder/Api/V1/Invitation/InvitationResponder.php) formats no-store `202` once issuance returns, or `503` when the Action catches `DbalTransactionOutcomeUncertain`. Both use the allocated ID. The uncertain branch skips `UserInvited` and is not proof of rollback; the caller must not replay issuance. A delivery failure does not undo a confirmed commit or make `202` a mail receipt. |

The [Action test](../../tests/Unit/Adapter/Http/Api/V1/Invitation/IssueInvitationActionTest.php) supplies the typed
uncertain outcome and checks the original ID without replay. No lost PostgreSQL acknowledgment was induced.
The [PostgreSQL issuance test](../../tests/Integration/InvitationIssuanceTest.php) uses a **separate normal commit**
to check exact-ID restricted inspection, invite-only read denial and committed effects before private capture.
The [delivery failure test](../../tests/Integration/PostgresInvitationDeliveryTest.php) checks recovery of the same
ordinary grant and delivery ID. AccessControl’s [locked package evidence](https://github.com/johnnickell/fight-access-control/blob/675b87c41db1f826328d0a12390cf3fc5616b794/planning/tasks/00269-TASK.md#completion-notes)
models both uncertain outcomes without replay and late-write rollback. Local capture is not inbox receipt;
this view does not verify production transport or activation.

## Custom Role definitions and permissions

[The Role routes](../../config/routes/03-catalog.php) declare exact write grants separately from catalog reads.
The [Role migration](../../migrations/postgresql-custom-roles.sql) defines those grants, and the
[bootstrap migration](../../migrations/postgresql-bootstrap.sql) preserves them for new bootstrap accounts.
PostgreSQL adoption does not backfill grants. A Role name, cookie, or catalog grant does not
authorize a write. The Action and Responder attributes declare the five OpenAPI operation IDs, input
properties and safe responses. Document export and its route parity check remain with [TASK-00041](https://github.com/johnnickell/project-slim/blob/e2934fc37fa2920e3ad030a69a02d2485ba375e4/planning/tasks/00041-TASK.md).

| Operation (OpenAPI ID) | Required grant | Closed JSON object | Success `data` |
| --- | --- | --- | --- |
| `POST /api/v1/roles` (`account_role_create`) | `CREATE_ROLES` | `{name}` | `201`, `{role_id}` generated by Slim; starts with no assigned Permissions |
| `PATCH /api/v1/roles/{roleId}` (`account_role_rename`) | `UPDATE_ROLES` | `{name, expected_revision}` | `200`, current safe Role record |
| `DELETE /api/v1/roles/{roleId}` (`account_role_remove`) | `DELETE_ROLES` | `{expected_revision, confirm: true}` | `200`, `null` after removal |
| `PUT /api/v1/roles/{roleId}/permissions/{permissionId}` (`account_role_grant`) | `MANAGE_ROLE_PERMISSIONS` | `{expected_revision, confirm: true}` | `200`, `{revision}` after ensuring membership |
| `DELETE /api/v1/roles/{roleId}/permissions/{permissionId}` (`account_role_revoke`) | `MANAGE_ROLE_PERMISSIONS` | `{expected_revision, confirm: true}` | `200`, `{revision}` after ensuring absence |

Use exact same Origin, live Bearer, lowercase canonical path UUIDs, and `application/json`. Names match
`ROLE_` followed by uppercase ASCII letters or underscores, at most 255 characters. Supply the exact revision
returned by the catalog, not a sequence computed by the client. No request accepts actor identity; each membership
request targets only the Permission in its path. A grant requires an existing `ADMIN_SAFE` Permission. A managed
Role is never editable; a managed Permission definition may still be eligible for assignment by tier.

[Role write admission](../../src/Adapter/Http/Catalog/RoleWriteSecurity.php) checks authentication and the
matched Action's grant before validating input. For a valid write it holds the grant row through commit. Current
fenced writers never update or delete grant rows; any future grant editor must preserve the lock order. The
Action uses its Common validation metadata and waits for the account writer fence only after mapping valid input.
Under that fence, the same actor and session are verified again before direct dispatch through the shared command bus.
[AccessControl handlers](../../config/application/account-custom-roles.php) commit the admitted transaction and
publish their canonical events for real changes after commit. The [Role store](../../src/Adapter/Persistence/Account/PostgresRoleRepository.php)
compares the complete predecessor and commits membership and revision together. The exact response revision is the
unchanged predecessor for an already-satisfied request, or its successor for a real change. It is not a post-commit
read that could see a later writer. Stale revisions are refused even when the desired membership already holds.
The shared editor sends one confirmed request per Permission, carries forward the server's exact revision, stops
on failure and rereads rather than replaying the draft. The host removes the protected table and editor during
live authority verification. It shows retained feedback only with matching authenticated identity and current
read authority. Reopen membership to inspect its latest state. No new event transport is used.

### Custom Role write flow

Arrows show runtime order. This view covers the five Role write operations, not credential setup, catalog
paging, or browser rendering. The command bus invokes the registered package handler.

```text
Browser -> Slim: Origin, matched Role write
        -> Authenticate the live caller; missing or stale bearer returns 401 here
        -> Begin PostgreSQL transaction; check and lock the Action's declared grant once
        -> Validate bounded JSON from Action metadata and map typed intent
           Denied grant or invalid input: return safe failure without waiting for the fence
        -> Take the account writer fence; verify the same live actor and session again
        -> Read the response predecessor where needed
        -> Action -> Common command bus -> AccessControl Role handler
             -> Package checks target, eligibility and expected revision
                Refused: no success evidence; return safe failure
                Confirmed no-op: no change or success evidence
                Changed: update Role, append package audit on the same connection
                         Audit insert fails -> roll back both; return safe error
             Commit -> package event for a real change
        <- Slim safe JSend response (a lost response does not prove rollback)
```

Role changes use the same [required audit store](#required-account-audit) as account changes. Evidence stays
private in PostgreSQL even after the Role is removed.

Responses use the same no-store JSend, safe error messages, and correlation headers as catalog reads. Missing or
stale authentication yields `401` with `WWW-Authenticate: Bearer`; missing grants, wrong Origin or disallowed
query input yield `403`. Bad field values, path IDs and missing confirmation yield `400`; oversized or non-JSON
bodies yield `413` or `415`. Authorized lookups of absent targets yield `404`. Stale revisions, managed or
assigned Roles, ineligible Permission grants, reserved or duplicate names and state conflicts yield `409`.
Unexpected failures use a safe `500` without database or audit details. Refresh the current Role or catalog
and obtain fresh intent after a conflict or unconfirmed write; never replay a stale edit. A transport or event
failure can occur after commit, so an error is not proof of rollback. No permission-definition write is exposed.

## Required account audit

[Schema 6](../../migrations/postgresql-account-audit.sql) renames the existing audit table to `account_audit`.
It preserves all prior Role evidence without rewriting account grants or sessions. No API exposes the rows, and
migration does not backfill earlier operations. Run the explicit account preparation command before startup;
for a store with Doctrine history, omit `--baseline`.

Activation, password change, reset completion and explicit own-session revocation append typed AccessControl
facts. Activation and reset completion use a server-generated anonymous actor ID: the validated grant identifies
the affected user, not an authenticated caller. Password change and own-session revocation take the actor from
live authenticated authority; revocation records the target session ID and internal command message ID. The
synchronous activation and password services do not supply message IDs. Login, refresh, logout, reset request and
routine reads do not add audit through this wiring.

[Account composition](../../config/application/account.php) binds one
[`PostgresAuditEvidenceRepository`](../../src/Adapter/Persistence/Account/PostgresAuditEvidenceRepository.php)
to the same PostgreSQL connection used by account writers. The owning operation appends inside its write
transaction, before commit, and reports success events only after commit. An audit insert failure rolls back the
account write and returns a generic error; independently committed admission attempts are not refunded. Do not
add audit in HTTP responders, post-commit subscribers or a separate transaction. First-admin setup writes
[permanent bootstrap evidence](../../src/Adapter/Persistence/Account/PostgresBootstrapEvidenceRepository.php)
inside the same transaction as the pending account and invitation. The separate audit store is not proof of
bootstrap eligibility or closure.

## Locked PHP contracts

[Composer's lock](../../composer.lock) selects Common **v2.2.0** (`7c13915cdd69eec4224d43891fee9eed09033e46`)
and AccessControl **v0.14.0** (`675b87c41db1f826328d0a12390cf3fc5616b794`). Slim uses Common's configured
bus, transactional port, password/JWT adapters and safe HTTP policy; AccessControl supplies the aggregate transitions,
activation and reset delivery workers, synchronous `UserAuthentication`, `PasswordManagement`, `SessionLifecycle`,
`TokenIssuer` and repository
constraints. JWT signature verification alone is not admission: Slim checks access type, lifetime and live User,
session and Role state. The [AccessControl integration guide](https://github.com/johnnickell/fight-access-control/blob/af3d08573fd7f1e3c6347c667d1df8c0023b729f/docs/user-authentication.md)
describes the coupled write and replay contracts. Slim records durable audit for custom Role writes; the
first-access stores do not implement broader User administration or its audit, and do not depend on internal
principal-resolution classes. They must not be
substituted for future administration adapters without qualifying the added contracts.

Unit tests use development-only `mikey179/vfsstream` **v1.6.12** for virtual files and test doubles for database
calls, temporary-file allocation, real paths and hard links. These tests check how Slim responds to failures. The
real SQLite import, PostgreSQL and filesystem integration tests remain responsible for migration, transactions and publication.
