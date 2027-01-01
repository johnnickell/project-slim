<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/fight-dark.svg">
  <img src="docs/assets/fight-light.svg" alt="Fight Slim Starter" width="440">
</picture>

# Fight Slim Starter

[![Build](https://github.com/johnnickell/project-slim/actions/workflows/build.yml/badge.svg?branch=develop)](https://github.com/johnnickell/project-slim/actions/workflows/build.yml)
[![PHP 8.5.14](https://img.shields.io/badge/PHP-8.5.14-777BB4?logo=php&logoColor=white)](composer.json)
[![Slim 4](https://img.shields.io/badge/Slim-4-334155)](composer.json)

Start with a Slim API and a React workspace. Explore the theme switcher on loopback or sign in over HTTPS to browse the Users directory with the appropriate permission.
[Fight Common](https://github.com/johnnickell/fight-common) provides validation and messaging.
[Fight AccessControl](https://github.com/johnnickell/fight-access-control) handles identity and permissions.

[Quick start](#quick-start) · [Account setup](docs/engineering/LOCAL_ACCOUNT.md) · [Local tooling](docs/engineering/LOCAL_TOOLING.md) · [Task board](planning/tasks/BOARD.md)

## Quick start

Install Docker with Compose and the [local tools](docs/engineering/LOCAL_TOOLING.md).
From the main checkout, run the following commands.

```sh
./bin/up
./bin/exec npm --prefix client ci --no-audit --no-fund
./bin/build
```

Use the HTTPS URL printed at startup for account work. Run `./bin/runtime status` to inspect the selected project.

## Invite the first local administrator

Follow the [account guide](docs/engineering/LOCAL_ACCOUNT.md) to prepare the database and mail delivery.
On a fresh installation, replace the example address with your own.

```sh
./bin/console access:bootstrap:admin admin@example.com --confirm
```

Keep the User ID for recovery. The account stays pending until the recipient activates it.

## Development

| Command | Purpose |
| --- | --- |
| `./bin/build` | Run the selected checks |
| `./bin/phpunit` | Run PHP tests in the prepared checkout |
| `./bin/planning-check` | Check planning records offline |
