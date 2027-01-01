# Local Development Runtime Contract

**Labels:** `wayfinder:grilling`
**Mode:** HITL
**Status:** Closed
**Gate:** —
**Map:** [Slim AccessControl Application](../slim-access-control-application-map.md)
**Depends on:** —

## Question

What complete, worktree-safe Docker contract makes the Slim starter easy to run and verify locally without claiming
production deployment readiness?

## Must decide

- Settle the responsibilities and process topology for Nginx, PHP-FPM, PHP-CLI workers, PostgreSQL, Redis, Mercure, and
  Cron-triggered scheduling.
- Define readiness, startup dependencies, restart and teardown behavior, and network and storage boundaries.
- Define host port exposure, checkout isolation, and concurrent-worktree behavior.
- Define the responsibilities and lifecycle semantics of `./bin/up`, `./bin/down`, `./bin/build`, `./bin/phpunit`,
  `./bin/composer`, and `./bin/exec`.
- Define the `.env.example` and secret-handling policy, including safe defaults and explicit setup.
- Separate local-development certification from production deployment and operations requirements.
- Define Swagger UI environment eligibility and decide which operational dashboards, if any, the local runtime needs.

## Resolution boundary

This ticket sets local runtime policy. It does not implement containers, select production infrastructure,
expose product operations or certify production readiness. Choose and verify concrete pins, probes, timeouts,
volume layouts and environment variables when implementing the affected service. No separate TASK or checklist
is required for those details.

## Resolution

Closed with maintainer approval. The choices below define the local runtime contract, not a claim that it has
been implemented or verified.

### Bounded existing starter runtime — TASK-00007

[TASK-00007](../../../tasks/archive/00007-TASK.md) implements only the existing PHP development `web` service under the
[README runtime contract](https://github.com/johnnickell/project-slim/blob/b161e0ad0398d50b42f4fa00777581c1c9728934/README.md#development-runtime). Its default Compose project and image derive
from the physical checkout path; Docker assigns an available loopback-only host port unless explicitly selected.
Project overrides require distinct ownership. Exec/tests require the running service; dependency installation
remains explicit through Composer. That slice refused foreign project resources and did not delete volumes.
It did not qualify the full runtime; see [current local tooling](../../../../docs/engineering/LOCAL_TOOLING.md#select-the-checkout)
for the later checkout and database boundaries.

### Settled direction

- Normal `./bin/up` should make the complete application runtime available rather than require feature profiles
  for workers, scheduling, or realtime. Nginx, PHP-FPM, PHP-CLI worker, scheduler, PostgreSQL, Redis, and Mercure have
  separate roles. [WF-004](WF-004-doctrine-persistence-and-bootstrap-contract.md) records the PostgreSQL choice that
  supersedes MySQL. Use logs and command-line checks for operations. No additional browser dashboards are
  required beyond Mailpit and Swagger. One-off CLI helpers need no permanently running helper container.
- `./bin/up` starts the selected checkout's services and checks readiness. Before admitting traffic through the
  gateway, wait for required services to become healthy within a bounded time and check that the database schema
  is current without changing it. Verify the selected app's HTTPS URL before reporting success. If a check fails,
  identify the cause and exit nonzero without trying to repair it. Dependency installation, database migrations,
  key generation and first-admin setup are separate explicit commands, never startup side effects.
- Keep `./bin/composer` for explicit dependency maintenance. `./bin/exec` and `./bin/phpunit` run against the
  selected checkout's running stack. `./bin/build` remains the single local and CI gate; it verifies rather than
  installing dependencies or repairing state.
- Commit `.env.example` with safe local defaults and clearly marked placeholders for required values. Explicit
  setup keeps real credentials and generated keys in ignored, checkout-local files. Do not commit secrets or
  start with placeholder credentials.
- Match Fight Agent OS Swagger environment eligibility: use an explicit allowlist of exact environment names.
  The example lists only `local`. An absent, empty or invalid allowlist, or an unset or unlisted environment,
  disables Swagger UI and its backing reads. Operators can deliberately allow other environments. Debug does
  not enable Swagger, and environment eligibility does not grant access. [WF-003](WF-003-slim-adr-and-openapi-contract.md)
  owns the viewer and its access policy.
- Long-running application services use `on-failure:3`. After retries are exhausted, surface the failure for
  operator diagnosis and explicit restart. Shared ingress keeps its own restart policy. On shutdown, workers stop
  accepting new jobs and get a bounded grace period to finish active jobs. Set the exact grace period and behavior
  on timeout in the worker contract.
- Share Fight Agent OS HTTPS ingress, not application data. Each running checkout owns its application
  PostgreSQL and Redis on a private network. Do not share their data or volumes between checkouts. Slim already
  supports [explicit HTTPS enrollment](../../../../docs/engineering/LOCAL_TOOLING.md#automatic-local-domain-registration)
  for primary and separate worktree hostnames. Only Slim's TLS gateway joins the shared bridge; the supplier
  verifies TLS to the gateway. DNS, trust, certificates and shared-service lifecycle stay explicit and separately
  owned, not startup or teardown side effects. Enrolled checkouts serve the app only through shared HTTPS
  ingress and publish no host ports. Unenrolled checkouts keep a loopback-only app port. Private services
  publish no host ports in either mode.
- Match Fight Agent OS teardown: `./bin/down` preserves the primary checkout's application data and volumes.
  `./bin/down --worktree <selector>` removes the selected TASK worktree's application and test storage, including
  its volumes. Neither command affects sibling checkouts or shared ingress.
- Tests use the selected checkout's disposable `postgres_test`, never the application database or its URL.
  Teardown removes the transient test database and its backing storage in either checkout, including any
  test-only volume. The current test service uses `tmpfs`; this does not introduce a named volume.
- Mercure stays private. Browser subscriptions pass through the shared proxy and Slim's Nginx at the same
  browser origin as the application; PHP publishes over the private network. Both proxy hops must support
  long-lived SSE connections without buffering. Direct Mercure attachment to shared ingress is not selected.

- Serve opt-in local Mailpit browser inboxes through Fight Agent OS ingress: `https://mail.local.project-slim.dev`
  for the enrolled primary checkout, and `https://mail-{wt-slug}.local.project-slim.dev` for an enrolled TASK
  worktree. Use the same slug as the worktree's app hostname. Each checkout owns its inbox and captured messages.
  Only the browser UI passes through that checkout's TLS gateway. Mailpit and SMTP stay on its private network;
  publish no Mailpit host ports. Stopping the worktree withdraws the route without clearing its opt-in. Explicit
  retirement removes the inbox binding and worktree-owned Mailpit containers and storage. Preserve peer inboxes,
  shared ingress, DNS enrollment, trust and shared certificates.
- Fight Agent OS [TASK-00682](https://github.com/johnnickell/fight-agent-os/blob/acdb31e1532d54d5a00dbe9b24ba71cdb685cfa4/planning/tasks/00682-TASK.md)
  supplies the primary route, and [TASK-00683](https://github.com/johnnickell/fight-agent-os/blob/369da1a959daae5dc3541f94b7682a112d8d4e92/planning/tasks/00683-TASK.md)
  depends on it for worktree inboxes. These are prerequisites for Slim's corresponding integrations and verification,
  not for the remaining planning decisions.

### Handoff

Use this contract in the owning implementation work when authorized. The Mailpit prerequisites above still
apply to integration. This closure changes no TASK scope and authorizes no runtime changes or provisioning.
