# Changelog

All notable changes to this project are documented here. Releases marked
**breaking** carry an *Upgrading* section.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - Unreleased

First release of `spline/framework`.

### Added

- **Asking for the password again.** `IS_AUTHENTICATED_RECENTLY` (two hours)
  and `IS_AUTHENTICATED_VERY_RECENTLY` (five minutes) work on access-control
  rules and `#[IsGranted]`, decided from the authentication proofs every login
  now records on its token. A signed-in user denied one of them, or
  `IS_AUTHENTICATED_FULLY`, is sent to log in again and back, rather than
  refused; the windows are set with `SecurityConfigurator::recentAuthentication()`.
- **`debug:container`** lists every service id with the source that answers
  it (application, module, core, repository, the Symfony container, …), its
  lifetime, and what it overrides or shadows. Pass an id, or part of one, for
  its full description, including a `#[Service]` accessor of the same type that
  `'@method'` calls bypass `get()` through. `--source` and `--module` filter
  the list. The kernel exposes the same data as `describeServices()` and
  `describeService()` on `AppInterface`.
- **Optional packages for two-factor, JWT and Google sign-in.**
  `spomky-labs/otphp` (`^11.4.4`), `endroid/qr-code`, `firebase/php-jwt` and
  `psr/http-client` are suggested, not required, so applications that don't
  use these features don't install them. Using a feature without its package
  throws a `MissingPackageException` naming the `composer require` command.
- **`#[AsEventListener]` without a priority registers at priority 0.** The
  `before`/`after` ordering Symfony 8 added to the attribute is not read.
