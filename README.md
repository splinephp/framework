<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/spline-logo-white.svg">
    <img src="docs/images/spline-logo-black.svg" alt="Spline" width="400">
  </picture>
</p>

[![CI](https://img.shields.io/github/actions/workflow/status/splinephp/framework/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/splinephp/framework/actions/workflows/ci.yml)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%208-brightgreen.svg?style=flat-square)](https://phpstan.org/)
[![License: MIT](https://img.shields.io/badge/License-MIT-brightgreen.svg?style=flat-square)](https://opensource.org/licenses/MIT)
[![codecov](https://img.shields.io/codecov/c/github/splinephp/framework?style=flat-square)](https://codecov.io/gh/splinephp/framework)

A PHP framework for security-conscious SaaS applications, built from Symfony
components and Doctrine ORM around a kernel you can read end to end. Routing,
firewalls, authenticators, forms, Inertia, modules, and a
console with generators are all here. What is missing is the machinery:
no compiled container, no plugin system, no bundles, no bootstrap you have
to regenerate.

**In Spline, your App class is the container.** Most frameworks either
generate a container class you never read or hide one behind static
accessors. Here the container is a class you write: services are typed
methods on your `App`, lazily constructed and cached in properties you can
see. There is nothing to compile, because you already wrote what a compiler
would generate, and when you want to know where a service comes from, you
open the file and read it.

The same rule holds for everything else the kernel does. Authentication is a
method you can step through, not a chain of listeners. Configuration is a PHP
file that is `require`d, not a tree that is merged and cached. When something
goes wrong, the answer is in a stack trace, not in a compiler pass.

Hand-wiring has a ceiling, and Spline does not pretend otherwise. When the
service graph outgrows it, the application puts Symfony's DI container
*behind* the kernel with one line: autowired trees, tags, compiler passes,
modules that ship their own definitions. The kernel keeps first say on every
id it declares; only an unknown id reaches Symfony. Nothing you wrote by hand
has to be thrown away. See
[The Symfony container behind the kernel](docs/dependency-injection.md#the-symfony-container-behind-the-kernel).

## Why it exists

A SaaS application needs the same things on day one: an ORM, validation,
sessions, CSRF protection, firewalls, remember-me, brute-force limits, a
password hasher that does not leak timing. Assembling these from individual
packages means every team makes the same fifty decisions, slightly
differently, and gets a few of them slightly wrong. Reaching for a full-stack
framework gets the decisions made, but wrapped in a compiled container, an
event-driven kernel, a plugin system, and a generated bootstrap that exist to
manage the framework's own size rather than yours.

Spline is the middle that was missing. The components are Symfony's and
Doctrine's, mature and maintained by people who do that for a living. The
security model is the one those components were designed around, wired and
validated at boot. What is left out is every layer whose only job is to hide
the wiring, so the file you read is the resolution path that runs. Tooling
that earns its keep comes along as its own package, such as the `make:entity`
generator in [spline/maker](https://github.com/splinephp/maker), ported from
[MakerBundle](https://symfony.com/bundles/SymfonyMakerBundle/current/index.html);
tooling that exists to manage indirection does not.

## What Spline deliberately doesn't include

Each of these is a stated choice with a documented alternative, not a gap:

- **No event-driven control flow.** Extension happens through named seams:
  explicit interfaces (authenticators, user checkers, CSRF validators,
  package contracts answered in `config/services.php`), Doctrine's lifecycle
  events at the persistence layer, and plain method override — subclass your
  `App` and replace an accessor. The kernel does dispatch PSR-14
  [events](docs/events.md), but as notifications after the fact — a login,
  a stored upload, a handled request — never as hooks a listener can steer.
  Internal control flow stays a readable call stack.
- **No queue abstraction.** Background jobs run on RoadRunner's first-party
  jobs plugin — you are already running RoadRunner, and durability is a
  config swap, not a PHP layer. See
  [Background jobs](docs/deployment.md#background-jobs).
- **No mailer, no i18n.** Bring the PSR-compatible library your app needs and
  register it as an `App` method; the framework does not wrap what it cannot
  improve.
- **No container-coupled console.** The framework ships console commands,
  not a `bin/console`; the runner is application code. Boot it without the
  app container and construct each command by hand, so a wiring bug can never
  take down the tool that fixes it. See
  [Console](docs/console.md#how-the-console-is-bootstrapped).
- **Security headers live at the edge** (nginx/Caddy/CDN), where they also
  cover static assets — see
  [What the framework does not handle](docs/security.md#what-the-framework-does-not-handle).

## What it solves

- **Fast boot.** No DI compile step, no cache invalidation, by default.
  Config files are loaded with `require`; OPcache handles the rest. The
  opt-in Symfony container is compiled per boot outside prod and dumped
  once in prod.
- **Transparent control flow.** No listener can change a decision. Reading
  `handleAuthentication()` top-to-bottom shows exactly what runs; the
  events it dispatches are inline and greppable, and dispatched after the
  state they report is committed.
- **RoadRunner-aware.** Every stateful service implements
  [`ResetInterface`](src/Core/ResetInterface.php); the kernel rebuilds its
  `ApplicationStateInterface` state (`ApplicationState`) per request.
  The worker loop stays in your application rather than behind a runtime — see
  [Deployment](docs/deployment.md#roadrunner).
- **Security hardening already wired.** Symfony-style firewalls with
  method/host/IP restrictions; path- and attribute-based access control with a
  role hierarchy and trust-level attributes (`IS_AUTHENTICATED_FULLY`,
  `IS_IMPERSONATOR`, …); CSRF rotation on login; session-fixation defence;
  remember-me with optional persistent tokens (theft detection and rotation);
  HTTPS channel upgrades; brute-force protection; a token unserialize allowlist;
  password timing-parity; credential-length DoS caps; and boot-time
  firewall-config validation.
- **Strict typing.** PHP 8.4+, `declare(strict_types=1)` throughout. The
  PSR-7 implementation is `spline/http`, a separate package the framework
  depends on: a strict-typed fork of `nyholm/psr7` under the
  `Spline\Http` namespace.

## Quick start

```bash
composer require spline/framework
```

Your application supplies three small pieces — an `App` class, an `AppFactory`
and a front controller. [Getting started](docs/getting-started.md) shows them,
and the framework's test application in [`tests/App/`](tests/App/) is a
complete working example.

## A minimal controller

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Spline\Framework\Core\AbstractController;
use Spline\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Routing\Attribute\Route;

final class HelloController extends AbstractController
{
    #[Route('/hello/{name}', methods: ['GET'])]
    public function show(string $name): ResponseInterface
    {
        return Response::json(['message' => "Hello, {$name}"]);
    }
}
```

`AbstractController` is a concrete base class despite its name — it is not
declared `abstract`. The kernel fills its protected properties
(`entityManager`, `tokenStorage`, `urlGenerator`, `userProvider`, `validator`,
`flashBag`, `inertia`) right after construction. Extending it is optional: any class the
router resolves works, and only subclasses get that treatment.

## Documentation

Full guides under [docs/](docs/index.md):

- [Getting started](docs/getting-started.md) — install, configure, and run your first app
- [Kernel](docs/kernel.md) — request lifecycle, service container, boot
- [Routing](docs/routing.md) — routes, parameters, access control
- [Controllers](docs/controllers.md) — controllers and parameter attributes
- [Inertia](docs/inertia.md) — returning Inertia pages, the renderer, the module
- [Dependency injection](docs/dependency-injection.md) — wiring services with config files
- [Modules](docs/modules.md) — self-contained feature packages: manifest, conventions, lifecycle
- [Templates](docs/templates.md) — layouts, snippets, sections, asset helpers
- [Security](docs/security.md) — firewalls, access control, CSRF, roles, trust levels
- [Authenticators](docs/authenticators.md) — form login, JWT, OAuth 2.1, 2FA, remember-me, brute-force
- [Database](docs/database.md) — Doctrine ORM, QueryBuilder, pagination, soft delete
- [Forms](docs/forms.md) — validation, `ValidationResult`, payload mapping
- [Exception handling](docs/exception-handling.md) — turning exceptions into HTTP responses
- [File uploads](docs/file-uploads.md) — validating and storing uploaded files
- [Console](docs/console.md) — built-in commands (`debug:firewall`, `security:validate`), writing your own
- [Toolkit](docs/toolkit.md) — array, file, string, and directory utilities
- [Testing](docs/testing.md) — PHPUnit, EntityFactory, static analysis
- [Deployment](docs/deployment.md) — Nginx/Caddy, permissions, RoadRunner, databases
- [Configuration](docs/configuration.md) — environment variables and config reference

Start with the [introduction](docs/index.md) for the architecture overview and
the design philosophy the rest of the documentation assumes.

## Requirements

- PHP 8.4 or later
- Composer
- Extensions: `curl`, `dom`, `fileinfo`, `intl`, `libxml`, `pdo`,
  `simplexml`, `sqlite3`, `zip`
- Image processing lives in its own package, [spline/image](https://github.com/splinephp/image)

The Symfony components are on the **8.x** line (`^8.0`), the one current Laravel
releases and new Symfony applications run on, so Spline packages install
alongside them. The constraint accepts every 8.x release, so moving within the
line is a `composer update`. Until 8.4 — the next LTS, due November 2027 — each
8.x minor release is supported for eight months, so keep up with them. The PHP
floor is raised when the language adds something the kernel wants — property
hooks and asymmetric visibility drove 8.4.

See [`composer.json`](composer.json) for the canonical dependency list.

## License

MIT. See [LICENSE](LICENSE).
