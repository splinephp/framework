<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="images/spline-logo-white.svg">
    <img src="images/spline-logo-black.svg" alt="Spline" width="400">
  </picture>
</p>

Spline is a lean PHP framework for building modern web applications. It works well with [Inertia.js](https://inertiajs.com/) and Vue.js — controllers return JSON props to Inertia while the PHP template engine handles server-rendered views. Routes are declared with attributes, dependencies are wired in config files. No magic, no auto-wiring surprises — and when an application grows past hand-wiring, Symfony's DI container is one line away, behind the kernel rather than in front of it.

Spline makes deliberate choices to stay small and fast. Extension happens through named interfaces, plus Doctrine's lifecycle events at the persistence layer; the kernel's own [events](events.md) are notifications of what already happened — a login, a stored upload, a handled request — not hooks that steer it.

## Design philosophy

**Your App class is the container.** Symfony compiles a container class you never read; Laravel hides its container behind facades. In Spline, the container is a class you write: services are typed methods on your `App`, lazily constructed and cached in properties you can see. `config/services.php` is the thin layer that answers `get()` calls — controller dependencies and package interfaces — mostly by delegating to those methods. There is nothing to compile because you already wrote what a compiler would generate.

**Explicit over implicit.** Every dependency is declared in a config file or an `App` method you can open and read top to bottom. There is no classpath scanning, no annotation magic, no container that builds itself at runtime. You can grep any interface name and find exactly where it is wired.

**Grows with the application.** Creating services on the kernel is the right size for a small application, and it stays right for the core of a large one. When the graph gets bigger — autowired service trees, tagged services collected by compiler passes, modules that ship their own definitions — Symfony's DI container is the best answer, and Spline does not pretend otherwise: `Kernel::configureContainer()` puts it *behind* the kernel. The kernel resolves everything it declares itself; only an unknown id reaches Symfony; nothing Symfony does can override a line in `config/services.php` or an `App` method. The explicit layer stays the one you read first, and the compiled layer takes what benefits from compilation. See [The Symfony container behind the kernel](dependency-injection.md#the-symfony-container-behind-the-kernel).

**Readable auth flow.** Spline does not use a PSR-15 middleware pipeline for authentication. Middleware pipelines are order-dependent — move one layer and authentication silently breaks. A fixed pipeline solves the ordering problem but hides the flow across multiple classes. Spline's authentication lives in one place and reads as a straight sequence: restore session → run authenticators → enforce access control → resolve controller. You can follow it in the source without jumping between files. This is the default, not a wall: your `App` implements `handle()` itself (it is a PSR-15 request handler), so when a project genuinely needs a middleware stack you can wrap one around the kernel flow in your own `handle()` — Spline simply doesn't impose one.

**Minimal, scoped state.** The framework was designed for RoadRunner from the start — not adapted for it after the fact. Request-scoped state is isolated behind `ApplicationStateInterface` (`AbstractApplicationState` and its `ApplicationState` implementation), created fresh for every request and cleared after the response is sent. Services with no per-request state live for the lifetime of the worker. What gets cleared is explicit — `reset()` is yours to write, so nothing is torn down behind your back, and nothing you forget is torn down for you either.

**Pipelines over procedures.** The parameter resolver, the brute-force protection, the query builder — data flows through explicit transformations rather than accumulating in shared state. This is a functional programming instinct applied pragmatically to PHP.

**Standing on good shoulders.** Spline takes what works from the frameworks that came before it: Symfony's routing, security model, validator, and serializer; the factory pattern from Slim; the query builder API from Laravel; the disk abstraction from Laravel and Flysystem; the resolver pipeline from php-di/invoker and Symfony's argument resolver; the state model from Axum; and the maker command from the Symfony MakerBundle. The Kirby CMS philosophy of explicitness and filesystem clarity runs underneath all of it.

## What you get

- Attribute-based routing via Symfony Routing
- Explicit, hand-wired dependency injection through config files — with Symfony's DI container as an opt-in layer behind the kernel for applications that outgrow it
- Inertia.js-compatible JSON responses out of the box
- PHP template engine for server-rendered views
- Form login, HTTP Basic, API key, JWT, OAuth 2.1 (your app as provider), "Sign in with Google", remember-me, and TOTP two-factor authentication
- Doctrine ORM with migrations, a fluent QueryBuilder, and pagination
- Validation with request payload mapping
- File upload validation and storage
- Image processing (GD and ImageMagick) in a separate package, [spline/image](https://github.com/splinephp/image)
- Rate limiting via symfony/rate-limiter: a login throttle per firewall, `#[RateLimit]` per route
- Brute-force protection (file-based or Redis)
- Console commands with Doctrine and maker support
- Array, string, file, and directory utilities
- RoadRunner compatible — see [Deployment](deployment.md#roadrunner) for a worker setup
- Background jobs via RoadRunner's first-party jobs plugin — no queue abstraction of its own, by design; see [Deployment](deployment.md#background-jobs)

## Requirements

- PHP 8.4 or higher
- Composer
- Node.js 18+ (only for compiling frontend assets)

Symfony components are on the 8.x line (`^8.0`), the one current Laravel releases
and new Symfony applications use. See the [README](../README.md#requirements)
for the support window.

## Documentation

| Guide | What it covers |
|-------|----------------|
| [Getting started](getting-started.md) | Install, configure, and run your first Spline app |
| [Kernel](kernel.md) | The Kernel: request lifecycle, service container, boot |
| [Routing](routing.md) | Declaring routes, route parameters, access control |
| [Controllers](controllers.md) | Writing controllers and using parameter attributes |
| [Inertia](inertia.md) | Returning Inertia pages; the renderer, the module, shared props, flash |
| [Dependency injection](dependency-injection.md) | The App-class container, `services.php`, controller wiring |
| [Modules](modules.md) | Self-contained feature packages: manifest, conventions, lifecycle |
| [Templates](templates.md) | Layouts, snippets, sections, and asset helpers |
| [Security](security.md) | Firewalls, access control rules, CSRF, roles, rate limiting |
| [Authenticators](authenticators.md) | Form login, JWT, OAuth 2.1, 2FA, brute-force protection |
| [Database](database.md) | Doctrine ORM, QueryBuilder, pagination, soft delete |
| [Forms](forms.md) | Validation, `ValidationResult`, request payload mapping |
| [Exception handling](exception-handling.md) | Turning exceptions into HTTP responses, custom handlers and formatters |
| [Events](events.md) | What the kernel announces — logins, failures, impersonation, uploads, handled requests — and how to listen |
| [File uploads](file-uploads.md) | Validating and storing uploaded files |
| [Console](console.md) | Built-in commands, writing your own |
| [Toolkit](toolkit.md) | Array, file, string, and directory utilities |
| [Testing](testing.md) | PHPUnit, EntityFactory, static analysis |
| [Deployment](deployment.md) | Nginx/Caddy, permissions, RoadRunner, switching databases |
| [Configuration](configuration.md) | Environment variables and config file reference |
