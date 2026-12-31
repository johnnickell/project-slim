# Slim API v1 request and response ownership

Middleware handles input and authorization outside the Action and Responder trees. The Action invokes the existing application operation; the Responder owns safe presentation, status and headers.

![Historical request-order diagram at 3401539, before build-time form metadata export](request-flow.png)

[Editable SVG](request-flow.svg). Render the PNG on macOS with `sips -s format png request-flow.svg --out request-flow.png` from this directory.

| Path | Source trace |
| --- | --- |
| Auth mutations | [`01-account.php`](../../../config/routes/01-account.php) adds `AccountInput` last so Slim executes it before the operation guard. [`LoginAction::handle()`](../../../src/Adapter/Http/Api/V1/Auth/LoginAction.php) calls the existing authentication service and passes its result to [`AuthResponder::session()`](../../../src/Adapter/Http/Responder/Api/V1/Auth/AuthResponder.php). |
| Owned-session revoke | The same routes file adds `AccountActionSecurity` last so it checks permission and live authority before `AccountInput`. [`RevokeOwnedSessionAction::handle()`](../../../src/Adapter/Http/Api/V1/Me/RevokeOwnedSessionAction.php) dispatches through the command bus and delegates response formatting to [`OwnedSessionsResponder`](../../../src/Adapter/Http/Responder/Api/V1/Me/OwnedSessionsResponder.php). |
| Role writes | [`03-catalog.php`](../../../config/routes/03-catalog.php) adds `RoleWriteSecurity` last so it runs before input. [`CreateCustomRoleAction::handle()`](../../../src/Adapter/Http/Api/V1/Role/CreateCustomRoleAction.php) dispatches through the command bus and hands confirmed output to [`RoleWriteResponder`](../../../src/Adapter/Http/Responder/Api/V1/Role/RoleWriteResponder.php). Nested membership routes stay in `Role`. |
| Shared form rules | [`AccountInput::process()`](../../../src/Adapter/Http/Account/AccountInput.php) decodes the bounded body once and passes the matched Action's `handle()` declaration to Fight Common validation. The [build check](../QUALITY-GATE.md#phase-ownership-and-failures) verifies the shipped files for named declarations. [`ValidationAction::handle()`](../../../src/Adapter/Http/Api/V1/Validation/ValidationAction.php) serves those files through `AccountResponder` without doing any rule projection. |
| Shared presentation | [`AccountResponder`](../../../src/Adapter/Http/Responder/Api/V1/AccountResponder.php) supplies a shared success envelope. [`CatalogResponder`](../../../src/Adapter/Http/Responder/Api/V1/CatalogResponder.php) presents Role and Permission reads. |

Arrows and numbered columns show request order, not a static dependency graph. A rejected request stops before the remaining stages. The view omits global middleware, reads other than public form metadata, and the work inside authentication, command bus and transaction boundaries. See [local account request and persistence boundaries](../LOCAL_ACCOUNT.md#request-and-persistence-boundaries) for more context. The image traces source; it is not a runtime capture.
