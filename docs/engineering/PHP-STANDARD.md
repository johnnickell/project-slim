# Checking Slim against the Fight PHP standard

Use this guide for PHP changes and their independent review. The [Slim engineering standards](STANDARDS.md)
state the rules. A green build does not establish that every rule is met. For each applicable rule or changed
example, record **aligned**, **gap**, **scoped exception**, or **unverified**, with the revision, command or source
path, result and reason. If a tool or prerequisite is missing, report what could not be measured.

## Repeatable checks

Start at the repository root on the proposed revision. Record `git rev-parse HEAD` and `git status --short`.
On a clean checkout that needs setup, follow [local tooling](LOCAL_TOOLING.md#select-the-checkout) for the
locked Composer and frontend dependencies and the checkout-owned `web` service. Use the explicit worktree
selector for lifecycle commands. Run `./bin/planning-check` for planning and `./bin/build` for the required
gate. Reuse a qualifying application receipt reported by the build; do not rerun tests just to read coverage.
Planning validation is offline and fails on invalid records, broken local file references or stale projections.

| Rule | Owning check and input | How to read the result |
| --- | --- | --- |
| Fight formatting | `./bin/exec vendor/bin/phpcs --standard=phpcs.xml -s` loads the ruleset in the installed Fight Common lock. [`phpcs.xml`](../../phpcs.xml) targets `src/`, `scripts/build.php`, `deptrac.php` and `rector.php`; vendor, generated files, bootstrap, routes, remaining tooling and tests are outside this **gate** scope. | Exit 0 means no reported errors or warnings in that scope. Errors or warnings fail. Use the wider diagnostic below for the maintained files the gate misses. Syntax passing is not formatting evidence. |
| Inward dependencies | `./bin/exec vendor/bin/deptrac analyse --config-file=deptrac.php --no-progress --report-uncovered --fail-on-uncovered --formatter=table` checks class, function and file references in `src/`, `config/`, `bootstrap/` and `public/`. It does not analyze vendor implementation, tests, tooling or generated frontend files. See [`deptrac.php`](../../deptrac.php). | Expect zero violations, skipped violations, uncovered edges, warnings and errors. Disallowed or uncovered dependencies fail. External PSR types are recognized by their published names, including the PSR-6 and PSR-16 exception interfaces; check the installed declaration for a new or disputed type. An allowed namespace is not proof that a concrete implementation belongs in an inner layer. |
| Executable lines | Read the existing `var/coverage/full/summary.json` and `junit.xml` from the gate. [The denominator](TESTING.md#denominator-and-interpretation) includes uncovered `src/**/*.php` and excludes upstream, tests, tooling and composition outside `src/`. | In the summary, compare `files.*.lines.Unit` to `files.*.lines.executable` per class file; inspect `uncovered_lines.Unit` and use source declarations if a file contains multiple classes. Less than 100% for a class with executable lines is a rules gap even when the gate passes. The reporter fails below 100% **combined** for Domain/Application, not for Unit alone. Missing PCOV fails the gate; branch coverage is unverified with this line-only driver. |

For the broader formatter check, inventory `git ls-files -- '*.php'`. At this slice all tracked PHP is maintained;
if generated PHP is later tracked, exclude only the identified generated paths and report them. Run the same
formatter on that inventory (explicit paths override the defaults). Check new maintained PHP not yet tracked by
passing its path to the same command. This is a diagnostic, not an extra gate:

```sh
git ls-files -z -- '*.php' | xargs -0 ./bin/exec vendor/bin/phpcs --standard=phpcs.xml -s --report=summary
```

**Formatting gap:** this wider check reports existing drift in `config/common/command.php`,
`config/routes/01-account.php`, `scripts/invite-first-admin.php`, `scripts/test.php` and test files such as
`tests/Unit/Adapter/Persistence/FirstAdminSetupTest.php`. Format those scopes in a follow-up before expanding the
existing gate. Do not exclude maintained scaffolding or test fixtures from the rule. **Script-language exception:**
`bin/exec` is a thin shell adapter to Compose; leave it as such rather than adding a PHP launcher for a shell tool.

### Dependency probe

Use a disposable, prepared feature checkout with no gate running. If the path does not exist, temporarily add
`src/Application/Task00048BoundaryProbe.php`:

```php
<?php

declare(strict_types=1);

namespace App\Application;

use Psr\Cache\CacheException;
use Psr\Log\LoggerInterface;

final readonly class Task00048BoundaryProbe
{
    public function __construct(private LoggerInterface $logger, private CacheException $failure)
    {
    }
}
```

Run the Deptrac command above. The two PSR interfaces should pass. Add `private \Psr\Log\NullLogger $implementation`
and `private \Slim\App $framework` as two more constructor parameters. Repeat the same check: expect two
`DependsOnDisallowedLayer` violations from Application to Infrastructure and a nonzero exit. Remove only the
probe you created and confirm it is absent before running any gate or committing. Do not add this fixture to PHPUnit.

## Source review: two real entries

### HTTP: read one Role

**Aligned:** Follow the [`GET /api/v1/roles/{roleId}` registration](../../config/routes/03-catalog.php) to
[`GetRoleAction::handle()`](../../src/Adapter/Http/Catalog/GetRoleAction.php). It declares
`RequiresPermission('READ_ROLES')`. [`AccountActionSecurity::process()`](../../src/Adapter/Http/Account/AccountActionSecurity.php)
reads the matched Action requirement and admits the authenticated principal before the Action validates the route
ID through [`CatalogInput::id()`](../../src/Adapter/Http/Catalog/CatalogInput.php). The Action constructs one
`GetRoleById` query with a typed `RoleId`; [`CatalogReads::read()`](../../src/Application/Account/CatalogReads.php)
also checks the actor and calls `QueryBus::fetch()` once. [Composition](../../config/application/account-catalog.php)
routes that query to `PostgresCatalogReads`. [`CatalogResponder::respond()`](../../src/Adapter/Http/Catalog/CatalogResponder.php)
projects the result without reads or policy. Review `testCatalogContract` in
[`tests/Integration/CatalogReadsTest.php`](../../tests/Integration/CatalogReadsTest.php) for the allowed result,
anonymous and unauthorized responses, and malformed ID. The route is a read, so create-ID allocation is N/A.

**OpenAPI gap:** `GetRoleAction::handle()` and `CatalogResponder::respond()` do not declare operation or response
metadata. Add metadata and qualify the export separately, preserving the route, permission, status and response fields.

### Console: invite the first administrator

**Scoped exception:** [`scripts/invite-first-admin.php`](../../scripts/invite-first-admin.php) is a trusted local
operator bootstrap, not an authenticated HTTP/Console user operation. It requires CLI and one validated mailbox;
operating access to the checkout and configured account resources is the trust boundary, not an app permission.
It resolves [`InviteFirstAdmin`](../../src/Application/Account/InviteFirstAdmin.php) at the composition edge and
calls `invite()` directly, not a create Command. The use case generates `RoleId` and `UserId` inside the transaction,
commits Role assignment, grant and singleton claim together, and dispatches `DeliverUserInvitation` via the
configured `CommandBus` **after** commit, once if the matching delivery is due, otherwise not at all. The same
canonical address can recover the existing delivery; a different claim is refused. Follow
[`config/application/account.php`](../../config/application/account.php) to the package handler registration.
Inspect `testDeliveryUsesCommittedState` and `testExistingClaimIsNeverReissued` in
[`FirstAdminSetupTest`](../../tests/Unit/Adapter/Persistence/FirstAdminSetupTest.php); do not run the real
invitation against an active account store as a check. An ordinary future create entry is not this exception:
check caller permission, create the typed ID at entry and carry it in one dispatched creation command.

**Naming gap, no API change:** `InviteFirstAdmin` has private readonly constructor-injected dependencies and
uses canonical `CommandBus`, `UserRepository` and `ActivationGrantRepository` contracts. Its promoted `$commands`,
`$users` and `$grants` names hide those roles; prefer `$commandBus`, `$userRepository` and
`$activationGrantRepository` internally. Inspect `git grep -n 'new InviteFirstAdmin'` and the constructor in the
composition and test paths above. Current in-tree constructions are positional; external callers may still use
`commands:`, `users:` or `grants:`. Preserve constructor parameter names if migrating internal names (assign to
explicit private readonly properties), or treat renaming parameters as a separate compatibility change.

## Ownership and test follow-ups

- **Aligned in the sampled paths:** Thin HTTP mapping and injected Application coordination keep transport,
  persistence and transactions apart. The catalog adapter uses the public typed query, ID and View. The console
  uses canonical package messages and repositories with no forwarding aliases. Inspect imports for a meaningful
  Fight helper and require a `use function` import if one is used; neither sampled entry calls a namespaced helper.
  These traces are not a repository-wide SOLID or domain-model review.
- **Layout and visibility gaps:** `Adapter/Http/Catalog` starts with transport rather than capability. The owned
  `Application/Account` directory mixes catalog and bootstrap responsibilities; `AccountPrincipal` exposes public
  promoted fields consumed by account authorization and response code. Plan moves and visibility changes with
  callers, autoloading and public use checked first. There is no owned `src/Domain/` to assess for aggregate layout.
  Do not add a forwarding layer or invent a Slim aggregate to satisfy the layout.
- **Coverage review:** For the [Home Action](../../src/Adapter/Http/Action/Web/HomeAction.php) and
  [Home Responder](../../src/Adapter/Http/Responder/Web/HomeResponder.php), compare the `summary.json` result with
  [`HomeActionTest`](../../tests/Unit/Adapter/Http/Action/Web/HomeActionTest.php). The tests check public vs. account
  shell output, a missing bundle and unprepared transport. Line hits do not prove that every branch has a meaningful
  assertion. Address any missing outcome tests and per-class enforcement separately; do not count other suites as Unit.
- **Unit layout gap:** `InviteFirstAdmin` has outcome tests under `tests/Unit/Adapter/Persistence/` rather than
  the matching `tests/Unit/Application/Account/` path. Review the seams before moving tests; do not classify by
  folder alone. Report expanded cases, skips and runtime from JUnit against the
  [suite balance guide](STANDARDS.md#test-quality-and-suite-balance); the ratios are guidance, not quotas.
- **Not exercised:** Slim has no MCP entry in these paths. Inspect registered entry points when reviewing MCP
  changes; do not infer any MCP authorization or dispatch result from HTTP, CLI or dependency checks.
