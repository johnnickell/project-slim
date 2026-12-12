# Slim Architecture Boundary

Slim owns the `src/` composition root, explicit `Fight\Common\Application\Service\Container` definitions, routes, middleware, handlers, HTTP boundary, and future framework adapters. Fight Common and Fight AccessControl remain public Composer dependencies; copied Domain or Application trees and unpublished package internals are prohibited.

Adopt the reusable Fight Agent OS foundation one-to-one by default, excluding its domain-specific behavior. The
[accepted ownership ADR](planning/adr/0001-application-ownership-and-orchestration.md) and
[engineering standards](docs/engineering/STANDARDS.md) govern composition, naming, HTTP, testing and delivery.
Every sorted `config/{parameters,common,application}/*.php` module returns one registration callable; command/query/
event modules own their shared pipelines. New application services extend this graph rather than replacing buses.

The bootstrap exposes a public browser workspace by default, even when account configuration is invalid. Slim owns the React shell in `client/` and uses the
released React Foundation account, controls and style exports. With a prepared HTTPS origin, Slim supports
invite-only account access, password management, own-session management and [access catalogs](docs/engineering/LOCAL_ACCOUNT.md#catalog-reads)
with [custom Role management](docs/engineering/LOCAL_ACCOUNT.md#custom-role-definitions-and-permissions), backed by the configured PostgreSQL database. Password reset
mail uses private file capture; invitations use their configured provider. An isolated preview
selects its own disposable resources. See the [account setup, runtime diagram and API contract](docs/engineering/LOCAL_ACCOUNT.md).

```text
Build: web image's npm -> client/ (Slim source + public package lock) -> public/build/ (generated)
1. Browser GET / -> Slim router -> IndexAction reads public/build/index.html and returns HTML
2. Browser GET /build/assets/... -> web serves the generated assets -> React renders the workspace
```

The arrows show build and request order. [The Slim route](config/routes/02-web.php),
[the HTTP Action](src/Adapter/Http/IndexAction.php) and [Vite's output settings](client/vite.config.ts) define this
flow. There is no frontend service or catch-all route. The prepared HTTPS origin also serves the same shell at
`/activate`, `/sign-in`, `/reset-password`, `/reset-password/complete`, `/change-password`, `/sessions`, `/roles` and `/permissions`, and admits
requests to its versioned account API.
