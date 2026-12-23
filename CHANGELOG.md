# Changelog

All notable changes to this project are documented here. Unreleased work and
the most recent release are in this file in full; every earlier release has its
own file under [`releases/`](releases/), listed at the bottom. Releases marked
**breaking** carry an *Upgrading* section.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
While the project is in the `0.x` series the public API is not considered stable:
behaviour may change in any minor release.

## [Unreleased]

## [0.2.0] - 2026-12-23

**Breaking.** Fixes a security issue in persistent remember-me; see *Upgrading*.

### Upgrading

- **Require `^0.2`.** A `^0.1` constraint does not accept this release.
- **`Func::compose()`**: reverse the arguments, or call `Func::pipe()` to keep
  the reading order.
- **A custom `RememberMeTokenProviderInterface`**: store and return
  `PersistentToken::$passwordFingerprint`. It is an empty string or a 64
  character hash, so a database-backed provider needs a column for it that
  defaults to `''`. `FileTokenProvider` needs no change.
- **Persistent remember-me**: users signed in through a token issued before the
  upgrade sign in once more. Signed cookies, the default, are not affected.
- **Uploads stored as `.svgz`, `.xml`, `.js` or `.mjs`**: pass
  `allowUnsafeExtension: true` to `saveTo()`, for a directory that is not served.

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
  a 422, or an error in the `ValidationResult`. It used to be a 500.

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

## Earlier releases

- [0.1.0](releases/0.1.0.md) - 2026-11-30

[Unreleased]: https://github.com/splinephp/framework/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/splinephp/framework/compare/v0.1.0...v0.2.0
