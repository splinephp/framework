# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
While the project is in the `0.x` series the public API is not considered stable:
behaviour may change in any minor release.

## [Unreleased]

### Added

- **`JsonApiRouteLoader`** generates the CRUD and relationship routes of the
  resources in a `spline/json-api` configuration file (route type `json_api`).
  Declared roles are enforced by the kernel, and writes without declared roles
  require a signed-in user.
- **`ExceptionHandler` renders the exceptions of `spline/json-api`** with their
  own status, code and `source`. They used to come out as a bare 400.

### Changed

- **BREAKING: `Func::compose()` applies right to left**, as composition does
  in mathematics: `compose($f, $g)($x)` is now `$f($g($x))`. It used to run
  left to right, the same as `pipe()`. Reverse the arguments to keep the old
  result, or use `Func::pipe()`, which still runs in reading order.
  `compose()` now returns a `\Closure`.

- **BREAKING: persistent remember-me tokens carry a password fingerprint.**
  Custom `RememberMeTokenProviderInterface` implementations must store and
  return `PersistentToken::$passwordFingerprint`; a database-backed one needs
  a column for it. Tokens stored before this release have none and are refused,
  so those users sign in once more.

- **`Upload::saveTo()` also refuses `.svgz`, `.xml`, `.js` and `.mjs`**, anywhere
  in the name. Pass `allowUnsafeExtension: true` to store them.

### Fixed

- **Security: a password change now invalidates persistent remember-me
  cookies.** Only the default, signed cookies were invalidated before.

- **Wrongly typed input for `#[MapRequestPayload]` and `#[MapQueryString]`** is
  a 422, or an error in the `ValidationResult`. It used to be
  a 500.

- **`HEAD` on the login and two-factor pages** is answered like `GET`. The
  login page used to redirect to itself.

- **JSON:API error documents name version 1.1**, which is what they follow.

- **`Func::compose()` and `Func::pipe()` without functions** no longer fail by
  calling `null`. An empty composition returns its argument, and `pipe($x)`
  returns `$x`.

- **`Str::float()` with an exponent under a decimal-comma locale.** With a
  locale such as `de_DE` or `nl_NL` active, `Str::float('1e-8')` returned
  `'0'` instead of `'0.00000001'`, because the conversion used the
  locale-aware `%f`. It now uses `%F`.

## [0.1.0] - 2026-11-30

Initial public release. Requires PHP 8.4, Symfony 8 components and Doctrine
ORM 3.

### Added

- **A kernel you write as your container.** Services are typed methods on
  your `App` class, built lazily and cached in properties. Lookups go through
  the application's own services, then modules, the core services,
  authenticators and repositories, and finally autowiring. Nothing is
  compiled. When the service graph outgrows hand wiring,
  `Kernel::configureContainer()` puts Symfony's DI container behind the
  kernel; the kernel still answers every id it declares first.

- **`debug:container`** lists every service id with the source that answers
  it, its lifetime, and what it overrides or shadows. Pass an id, or part of
  one, for its full description; `--source` and `--module` filter the list.
  The same data is available from `describeServices()` and
  `describeService()` on `AppInterface`. `debug:events` lists the registered
  listeners.

- **Attribute routing and controllers.** Symfony `#[Route]` attributes on
  controllers extending `AbstractController`, typed argument resolution and
  PSR-7 requests and responses through [spline/http](https://github.com/splinephp/http).

- **Modules.** Self-contained feature folders with their own controllers,
  entities, migrations, services and listeners, registered with the kernel.

- **Security.** Firewalls with method, host and IP restrictions;
  form-login, HTTP Basic, API key, JWT, OAuth and "Sign in with Google"
  authenticators;
  path- and attribute-based access control with a role hierarchy and
  `#[IsGranted]`; remember-me with optional persistent tokens, theft detection
  and series rotation; switch-user; TOTP two-factor; CSRF with rotation on
  login; session-fixation defence; brute-force limits; HTTPS channel upgrades;
  a token unserialize allowlist; password timing parity; and firewall
  configuration validated at boot.

- **Asking for the password again.** `IS_AUTHENTICATED_RECENTLY` (two hours)
  and `IS_AUTHENTICATED_VERY_RECENTLY` (five minutes) work in access-control
  rules and `#[IsGranted]`, decided from the authentication proofs every login
  records on its token. A signed-in user denied one of them, or
  `IS_AUTHENTICATED_FULLY`, is sent to log in again and brought back, rather
  than refused. The windows are set with
  `SecurityConfigurator::recentAuthentication()`.

- **Doctrine ORM 3 and migrations**, with a query builder, pagination and
  repositories resolved through the kernel. The test suite runs against
  SQLite, MySQL 8.4, PostgreSQL 16 and SQL Server 2022.

- **Forms, validation and Inertia.js.** Symfony Validator for request data
  and first-class Inertia responses, alongside plain PHP templates.

- **Events.** A PSR-14 dispatcher for notifications after the fact, such as a
  login, a stored upload or a handled request. Listeners are registered with
  `#[AsEventListener]` or `getSubscribedEvents()`; a listener without a
  priority registers at priority 0. The `before`/`after` ordering keys
  Symfony 8 added are not read from the attribute, and a subscriber that uses
  them without a priority is refused at boot with a `LogicException`.

- **RoadRunner support.** Every stateful service implements `ResetInterface`
  and the kernel rebuilds its application state per request, so one worker
  serves many requests without leaking state between them.

- **Console commands** to inspect and check an application: `debug:router`,
  `debug:controllers`, `debug:firewall`, `security:validate`, `modules:list`,
  `app:info` and `assets:sri`. The console runner is application code that
  boots without the app container. Code generators are in a separate
  package, [spline/maker](https://github.com/splinephp/maker).

- **Testing helpers.** Functional request testing, authenticated clients,
  fixtures and per-test database snapshots that restore on every supported
  platform.

- **Optional packages for two-factor, JWT and Google sign-in.**
  `spomky-labs/otphp`, `endroid/qr-code`, `firebase/php-jwt` and
  `psr/http-client` are suggested, not required. Using a feature without its
  package throws a `MissingPackageException` naming the `composer require`
  command.

- **Toolkit.** String, array, file, directory, MIME and HTML utilities ported
  from Kirby CMS 6.

[Unreleased]: https://github.com/splinephp/framework/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/splinephp/framework/releases/tag/v0.1.0
