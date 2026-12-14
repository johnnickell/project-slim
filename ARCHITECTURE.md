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
with [custom Role management](docs/engineering/LOCAL_ACCOUNT.md#custom-role-definitions-and-permissions) and a
[read-only Users directory](docs/engineering/LOCAL_ACCOUNT.md#users-directory), backed by the configured PostgreSQL database. Password reset
mail uses private file capture; invitations use their configured provider. An isolated preview
selects its own disposable resources. See the [account setup, runtime diagram and API contract](docs/engineering/LOCAL_ACCOUNT.md).

```text
Build: web image's npm -> Vite -> public/build/ (JavaScript, CSS and asset manifest)
1. Browser GET / or eligible unmatched GET -> Slim routing -> HomeAction reads the manifest
2. HomeResponder -> Fight Common TemplateEngine -> Slim index HTML with root-relative asset URLs
3. Browser -> generated assets -> React selects the page; ordinary links and history keep the account owner mounted
```

The arrows show build and request order. The [root route](config/routes/02-web.php) returns plain readiness before
there is a build. For other paths, the [routing middleware](config/middleware.php) tries the shell only after Slim
finds no route for a GET. [HomeAction](src/Adapter/Http/Action/Web/HomeAction.php) requires the prepared HTTPS
origin and an explicit HTML preference, and excludes API, MCP, asset and operational paths. Those paths, wrong
methods and requests that prefer JSON keep Slim's existing safe error behavior. There is no frontend service or
server-side list of React pages.

[HomeResponder](src/Adapter/Http/Responder/Web/HomeResponder.php) renders the [index](templates/index.html.twig)
from [Vite's manifest](client/vite.config.ts). [Slim's React host](client/src/main.tsx) renders unknown pages as
not found, keeps the active account owner through in-page navigation, and leaves activation and reset-completion
entry links as full document loads for one-time credential intake.
