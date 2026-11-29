# Dependency injection

**In Spline, your App class is the container.** Symfony compiles a container class you never read; Spline skips the compiler because you write that class yourself — services are typed methods on `App`, lazily constructed and cached in properties you can see. The config files described below are the container's *edges*: `config/controllers.php` says what each controller receives, and `config/services.php` answers `get()` calls (controller dependencies, package interfaces), mostly by delegating to your `App` methods.

By default, Spline does not auto-wire dependencies (see [Autowiring, opt-in](#autowiring-opt-in)). Every dependency is declared explicitly — as an `App` method or a config entry. This keeps the wiring visible, greppable, and easy to reason about.

Three config files control how services are resolved:

| File | Purpose |
|------|---------|
| `config/controllers.php` | Maps controller classes to their constructor dependencies |
| `config/services.php` | Declares the application's services via `ServiceConfigurator` |
| `config/container.php` | Optional: Symfony definitions behind the kernel — see [The Symfony container behind the kernel](#the-symfony-container-behind-the-kernel) |

The kernel pre-wires its own core services (router, session, entity manager, CSRF, serializer, …), so `config/services.php` only declares what the application adds on top — and can override any core service by re-declaring its id.

## Failure diagnostics

The container invests in its error paths so a wiring mistake is a one-glance fix:

- **Unknown ids suggest near-misses.** `get()` on a misspelled id lists close matches from every source the container knows — and when a match was registered by a module, says which one: `Did you mean "SplinePhp\Blog\Model\PostModel" (from module "blog")?`. When the miss happens inside another service's factory, the message also names the requester: `(needed by "App\Service\Mailer")`.
- **Circular dependencies print the full chain.** Two factories resolving each other — even indirectly, through any number of `get()` calls — fail with `Circular dependency detected: A -> B -> C -> A` instead of a stack overflow.
- **Service ids can be deprecated.** Renaming a service while keeping the old id alive for one release:

```php
$services
    ->set(MediaRepository::class, fn (App $app) => /* ... */)
    ->alias(MediaStore::class, MediaRepository::class)
    ->deprecate(MediaStore::class, 'The "MediaStore" id is deprecated, use "MediaRepository".');
```

Resolving the deprecated id still works but triggers an `E_USER_DEPRECATED` warning once per process. This is the intended migration path for module service renames.

## Wiring a controller

When a controller has constructor dependencies, list the interface or class names in `config/controllers.php`. In a plain list the array order must match the constructor parameter order.

```php
// config/controllers.php
use App\Controller\PostController;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

return [
    PostController::class => [
        CsrfTokenManagerInterface::class,
        SessionInterface::class,
    ],
];
```

Spline resolves each id through the container — kernel core services and `config/services.php` definitions alike — and passes the result to the constructor.

### Naming the arguments

Keying an entry by constructor parameter name passes the dependencies as named
arguments, so their order in the file does not matter:

```php
return [
    PostController::class => [
        'session' => SessionInterface::class,
        'csrf'    => CsrfTokenManagerInterface::class,
    ],
];
```

Prefer this for anything with more than two dependencies. A positional list that
drifts out of sync with the constructor fails *silently* when the mismatched
parameters share a type — two strings in the wrong order are still two valid
strings, and the mistake only surfaces as wrong behaviour at runtime. With named
keys the arguments cannot be transposed, and a key that does not match any
parameter raises `Unknown named parameter` at construction.

Keys must match the parameter names exactly, without the `$`. Mixing the two
styles in one entry is not supported — use either a plain list or an entry where
every element is named.

Controllers that are *not* listed in `config/controllers.php` are wired by
reflection instead, which reads the parameter names straight from the
constructor. Those are always passed by name.

## Kernel core services

The kernel wires these itself — every interface backed by a kernel accessor or a dependency-free construction. They are available to any controller or factory with no configuration at all, and an entry in `config/services.php` with the same id overrides the default.

| Interface | Resolved from |
|-----------|---------------|
| `ClockInterface` | `new Clock()` |
| `CsrfTokenManagerInterface` | `csrfTokenManager()` |
| `DebugStack` | the kernel's debug stack |
| `EntityManagerInterface` | `entityManager()` |
| `Environment` | `environment()` |
| `EventDispatcherInterface` | `eventDispatcher()` |
| `FlashBagAwareSessionInterface` | `session()` |
| `FlashBagInterface` | `session()->getFlashBag()` |
| `ParameterResolverInterface` | `parameterResolver()` |
| `ProfilerInterface` | `profiler()` |
| `ResponseFactoryInterface` | `new Psr17Factory()` |
| `ResponseInterface` | `new Response()` |
| `RouterInterface` | `router()` |
| `SerializerInterface` | `serializer()` |
| `ServerRequestInterface` | `request()` |
| `SessionIdleStatus` | `new SessionIdleStatus(idleSecondsRemaining())` |
| `SessionInterface` | `session()` |
| `Stopwatch` | `stopwatch()` |
| `TokenStorageInterface` | `tokenStorage()` |
| `UrlGeneratorInterface` | `urlGenerator()` |
| `UserCheckerInterface` | `new UserChecker()` |
| `UserPasswordHasherInterface` | `new UserPasswordHasher()` |
| `UserProviderInterface` | `userProvider()` |
| `ValidatorInterface` | `validator()` |

## Declaring services

`config/services.php` returns a closure that receives a `ServiceConfigurator` — the same shape as `config/security.php` and its `SecurityConfigurator`. Every factory closure receives the application as its only argument (omit the parameter when nothing is needed); type it as your concrete `App` for IDE completion on your accessors.

```php
// config/services.php
use App\App;
use App\Service\Mailer;
use Spline\Framework\DependencyInjection\ServiceConfigurator;

return function (ServiceConfigurator $services): void {
    $services
        ->set(Mailer::class, fn (App $app) => new Mailer(
            $app->entityManager(),
            env('MAIL_DSN'),
        ));
};
```

> **Application code.** `AppFactory` is not part of the framework. Your application provides it — typically `src/AppFactory.php` with `create(string $baseDir): AppInterface`, which builds the route loader, loads the config files and boots `App`. The framework's test application keeps a working one in `tests/App/AppFactory.php` to start from (see [Getting started](getting-started.md)).

The application factory applies it before boot, alongside the security configurator:

```php
$serviceConfigurator = new ServiceConfigurator();
(require $baseDir . '/config/services.php')($serviceConfigurator);

$app->configureServices($serviceConfigurator)
    ->configureSecurity($securityConfigurator)
    ->boot();
```

Then add the class to the controller's entry in `config/controllers.php`:

```php
PostController::class => [
    Mailer::class,
    CsrfTokenManagerInterface::class,
],
```

### `set()`, `shared()`, `alias()`

**`set()`** runs the factory on every `get()` — a fresh instance each time. Keep it for anything callers expect fresh (a `Response`, for example).

**`shared()`** is a request-scoped singleton: the factory runs once, the result is cached in the kernel's instance table, and `reset()` clears it after the response. Use it for services that are expensive to build — one that parses a config file, say — or that must be the same object everywhere within a request:

```php
$services->shared(MenuRegistry::class, fn (App $app) => new MenuRegistry(
    $app->baseDir . '/config/menus.php',
));
```

**`alias()`** points one id at another, resolved through the container. Use it to answer a package's interface with an application service without repeating its wiring:

```php
$services
    ->set(DefaultProps::class, fn (App $app) => new DefaultProps(/* … */))
    // The panel asks for SharedPropsInterface; this app answers with DefaultProps:
    ->alias(SharedPropsInterface::class, DefaultProps::class);
```

Aliasing a `shared()` target returns the same cached instance; aliasing a `set()` target builds fresh, like any other `get()`.

### Definition sets: `load()`

A package that wants to run on more than one host writes its wiring once, as
the array a PSR-11 container consumes: id => factory closure receiving the
container, or id => the id it aliases. `load()` takes that array — or an
object implementing `DependencyInjection\DefinitionsInterface` that returns
one — and registers each entry with `set()` (or `shared()` with
`shared: true`) and `alias()`:

```php
// A package's definitions, framework-free
namespace Acme\Panel;

final class PanelDefinitions implements DefinitionsInterface
{
    public function getDefinitions(): array
    {
        return [
            FormResolver::class    => fn (ContainerInterface $c) => new FormResolver($c->get(EntityManagerInterface::class)),
            ChangePublisher::class => NullChangePublisher::class,
        ];
    }
}

// config/services.php — the same set, into the kernel
$services->load(new \Acme\Panel\PanelDefinitions());
```

The closure receives the application, which is a `ContainerInterface`, so a
factory typed against PSR-11 needs no adapter; the same array loads into
PHP-DI as it is. Symfony's compiled container cannot hold closures, so a
package that also ships a bundle declares those ids in the Symfony DSL there.
A definitions class may also be listed in `config/modules.php` in place of a
module — see [Modules](modules.md#definition-sets).

## Wiring repositories

`config/repositories.php` is optional. Declare its contents with `configureRepositories()` and the map answers directly; declare nothing and `repositories()` derives the map from Doctrine's metadata on first use — every mapped entity's repository class, keyed by repository class — so `get(PostRepository::class)` works with no file at all (`AppContainer::getRepositoriesAndEntities()`).

Declaring is worth it for more than the file: a declared map keeps the mapping metadata out of service resolution entirely, so an id the container cannot answer is refused without building the entity manager to find that out.

An empty declaration means *nothing was declared*, not *there are no repositories* — so the usual `F::load($file, [])` for a file that is not there falls through to derivation rather than silently leaving every repository unresolvable. The key is the repository class; the value is the entity class it manages.

```php
// src/App.php — in the application's constructor
$this->configureRepositories($repositories);
```

```php
// config/repositories.php
use App\Entity\Post;
use App\Repository\PostRepository;

return [
    PostRepository::class => Post::class,
];
```

Either way, Spline passes the entity class to Doctrine's `EntityManager::getRepository()` and returns the result.

## The `fileMap` mechanism

The application factory passes the Doctrine config path to the kernel via `fileMap`:

```php
fileMap: [
    'doctrine' => $baseDir . '/config/doctrine.php',
],
```

## Parameter bag

The parameter bag stores scalar configuration values that can be referenced by name.

```php
// Setting a parameter (in your application factory or boot logic)
$this->setParameter('upload.maxSize', 5 * 1024 * 1024);

// Reading a parameter anywhere you have kernel access
$max = $this->getParameter('upload.maxSize');
```

Reference a parameter in a controller's dependency list using `%name%` syntax:

```php
// config/controllers.php
UploadController::class => [
    '%upload.maxSize%',
],
```

## Reflection fallback

If a controller class is not listed in `config/controllers.php`, Spline falls back to resolving its constructor arguments by reflection at runtime. Class-typed parameters are resolved from the container; `string` parameters are matched by name against the parameter bag.

> **Treat this as a safety net, not a wiring strategy.** It exists so a freshly scaffolded controller runs before you have wired it — nothing more. It runs reflection at request time, and it can silently produce wrong results: a parameter with a default value receives that default instead of the wired service. Every request that takes the fallback **logs a warning** naming the unwired controller, so the miss is visible in your logs rather than silent. Wire every controller explicitly in `config/controllers.php`; a controller that only works through the fallback is working by accident.

The full order for a controller is: `config/controllers.php` → [the Symfony container behind the kernel](#the-symfony-container-behind-the-kernel), when the application configured one and it knows the class (autowired, no warning) → reflection. An application that has outgrown `controllers.php` moves its controllers to Symfony, not to the fallback.

## Autowiring, opt-in

The container answers declared ids only. An application may switch on a
fallback for the ids nothing declares:

```php
$app->configureModules()
    ->configureServices($serviceConfigurator)
    ->configureAutowiring()
    ->boot();
```

From then on `get()` of an undeclared id that names an instantiable class
builds it from its constructor: each parameter with a class type the
container answers is resolved through `get()`, any other parameter takes its
default, or null when it allows one, and a required parameter nothing can
fill makes the class not autowirable — `get()` reports it as not found, with
the parameter named. `has()` agrees with `get()`.

This is the last source, after `config/services.php`, modules, the kernel's
core services, instances, authenticators, repositories and the Symfony
container behind the kernel, so
a declared id always wins and nothing already wired changes behaviour. The
plan for a class is reflected once per process and kept; after the first
resolve the cost is the constructor call. Autowired services are built on
every `get()`, like `set()`; declare an id with `shared()` when one object
per request matters.

The point is packages: a service with a fully typed constructor needs no
definition, on this container or on Symfony's. The application's own wiring
stays where it is — `#[Service]` accessors and `config/services.php` — and
stays explicit; autowiring does not replace the [reflection fallback for
controllers](#reflection-fallback), which keeps its warning.

## Circular dependency detection

Spline detects circular dependencies during resolution and throws a `RuntimeException`. Separately, you cannot inject the kernel itself into a service — that is blocked explicitly and throws a `LogicException`.

## The App class as a precompiled container

The kernel is a hand-wired, precompiled container — not an auto-wiring, reflection-based DI system. Every service is explicitly registered. There is no runtime class scanning and no annotation parsing at boot. `get()` looks the id up in a table and runs the factory it finds there; building a class from its constructor types happens only when [autowiring](#autowiring-opt-in) is switched on.

That is the right size for a small application and stays the kernel's model at any size. When the graph outgrows it, the answer is not to make the kernel cleverer but to put [the Symfony container behind it](#the-symfony-container-behind-the-kernel): the tables below stay exactly as they are, and only an id none of them answers goes further.

When you call `$this->get(SomeInterface::class)`, Spline walks the lookup tables in order:

1. Service definitions (`config/services.php` and modules) — checked first, so they override everything below
2. Kernel core services
3. Singleton instances (`$this->instances`)
4. Authenticators
5. Repositories
6. The container behind the kernel, when the application configured one — the only step that is not a table on the kernel
7. [Autowiring](#autowiring-opt-in), when switched on

For services used on every request, the fastest path skips `get()` entirely. Add a direct typed method to your `App` class. Spline's own `App.php` does this for `csrfTokenManager()`, `userProvider()`, `serializer()`, and `validator()`.

### Seeing where a service comes from

`debug:container` prints those tables as the kernel sees them: every id, the
source that answers it, whether it is shared or built fresh, and what it
replaced. Nothing is resolved, so it also works for a service whose factory
throws.

```bash
php bin/console debug:container                 # every id
php bin/console debug:container Mailer          # one id, or every id containing "Mailer"
php bin/console debug:container --module=blog   # what the blog module declares
php bin/console debug:container --source=core   # the kernel's own services
```

For one id it shows:

- **Source**: the first table that knows the id, which is the one `get()` uses.
- **Overrides**: earlier declarations this one replaced, such as `module "blog"`
  followed by `application`.
- **Shadows**: lower sources that also know the id and are never reached for it,
  such as `core` under an application override.
- **Alias of** and **Deprecated**, when the id was declared with `alias()` or
  `deprecate()`.
- **Accessor**: a `#[Service]` method that returns the same type. `'@method'` and
  direct calls use that method, so a `services.php` override of the id does not
  change what they return (see [Overrides do not intercept method
  calls](#overrides-do-not-intercept-method-calls)).

Ids that the [Symfony container behind the
kernel](#the-symfony-container-behind-the-kernel) answers only by calling back
into the kernel are not reported as shadows. A `container.php` definition of a
kernel id is.

### Method or services.php? The rule

- **Typed method on `App`** when *your own code* calls the service — application composition, hot paths. This is the primary registry: typed, IDE-navigable, verified by static analysis.
- **`config/services.php` entry** when *something asks the container* for it — a controller constructor dependency, a framework interface, a package contract. These entries usually delegate to the method: `->set(TotpService::class, fn (App $app) => $app->totpService())`.

One service, one construction site: the method. The `services.php` entry is just its container-facing name.

- **`config/container.php` definition** when the service wants Symfony's compiler rather than the App's accessors — an autowired tree of plain classes, something tagged for a compiler pass, a module's own definitions. See [Which container declares what](#which-container-declares-what).

### Overrides do not intercept method calls

A `services.php` definition wins inside `get()` — but `$this->mailer()` called directly on `App` (or via the `@mailer` syntax below) never touches the container. Overriding `Mailer::class` in `services.php` changes what controllers receive through `Mailer::class`; App-internal callers and `@mailer` still get the original. To replace a method-backed service everywhere, override the method — in `App` itself, or in a subclass of it. This asymmetry is by design: direct calls stay direct.

### The lazy loading pattern

Declare a nullable property, then initialize it once using `??=`:

```php
// src/App.php
private ?Mailer $mailer = null;

public function mailer(): Mailer
{
    return $this->mailer ??= new Mailer(
        $this->entityManager(),
        env('MAIL_DSN'),
    );
}
```

`??=` means: if the property is null, evaluate the right-hand side, assign it, and return it. On every subsequent call, the already-constructed instance is returned directly — no lookup, no closure, no type check.

### Wiring with the `@` string

Once you have a direct method on `App`, annotate it `#[Service]` and reference it by name in `config/controllers.php` using the `@` prefix. This calls the method directly on the kernel — no `get()` resolution chain, no table lookup:

```php
// src/App.php
use Spline\Framework\Attributes\Service;

#[Service]
public function mailer(): Mailer
{
    return $this->mailer ??= new Mailer(/* ... */);
}
```

```php
// config/controllers.php
return [
    PostController::class => [
        '@mailer',            // calls $this->mailer() directly
        '@entityManager',     // calls $this->entityManager() directly
        '%upload.maxSize%',   // reads from the parameter bag
    ],
];
```

The attribute is the allowlist: without it, every method on the App —
including protected kernel internals — would be one config string away from
being invoked. The kernel reflects the map once per process at boot (nothing
is dumped or cached on disk) and validates **every** `@` reference in the
controller map — the application's and each module's — right there, so all
mistakes surface at boot as one aggregate error instead of one request-time
explosion per typo. A typo gets a did-you-mean; an existing-but-unannotated
method gets told exactly which attribute to add. The kernel's own accessors
(`session`, `entityManager`, `tokenStorage`, …) and its abstract declarations
(`serializer`, `validator`, `userProvider`, `parameterResolver`) are already
annotated — an App override inherits the annotation from the declaration.

The three dependency syntaxes in `config/controllers.php`:

| Syntax | Resolved via |
|--------|-------------|
| `SomeInterface::class` | `$this->get(SomeInterface::class)` — walks the lookup tables |
| `'@methodName'` | `$this->methodName()` — direct call on the kernel |
| `'%paramName%'` | `$this->getParameter('paramName')` — parameter bag |

Use `@method` for any service that has a direct accessor on `App`. Reserve `InterfaceClass::class` for services reachable only by id — kernel core services and third-party services wired in `config/services.php`.

### `reset()` — RoadRunner and FrankenPHP only

Under PHP-FPM or the built-in dev server, each request spawns a fresh PHP process. The kernel is constructed, handles one request, and is discarded. `reset()` is never called and never matters.

Under RoadRunner or FrankenPHP, a single worker process handles many requests in sequence. The kernel persists. `reset()` is called after every response to clear objects whose lifecycle should match a single request rather than the lifetime of the worker.

Only add a service to `reset()` when it holds state that must not bleed into the next request — an accumulated log, a unit-of-work that tracked changes, an object constructed with the current user. Configuration, validators, serializers, and anything built purely from env vars or config files stay out of `reset()` and live for the entire worker lifetime.

`Kernel::reset()` is **abstract** — there is no framework implementation to inherit.
Your concrete `App` writes the whole method:

```php
// src/App.php — extends Kernel
public function reset(): void
{
    $this->state?->reset();
    $this->state = null;

    $this->entityManagerFactory?->reset();
    $this->resetServiceInstances(); // also expires shared() services from config/services.php

    // Only services that accumulate per-request state:
    $this->mailer = null;
}
```

A subclass of your `App` (a worker-runtime variant, say) *can* call `parent::reset()`,
because at that point the parent is concrete. Calling it directly from a class that
extends `Kernel` is a fatal error.

`resetServiceInstances()` drops the instance table and nothing else, which is
the whole of what the container has to forget between requests. What it
deliberately keeps is memoised: the autowiring plans, the `#[Service]`
allowlist, the discovered repositories and the deprecations already triggered.
Each of those is a pure function of your code, so it cannot go stale while the
worker runs — clearing them buys nothing, costs the reflection again, and makes
the same deprecation warn on every request. Call the method rather than
clearing a table yourself, and that distinction stays the framework's problem.

See [Deployment](deployment.md#the-reset-contract) for what
`AbstractApplicationState::reset()` covers and what it leaves to you.

If you run only PHP-FPM, you never need to touch `reset()`.

## The Symfony container behind the kernel

The kernel is the container, and stays it. What an application can add is a
second container *behind* it: a Symfony `ContainerBuilder`, compiled the way
Symfony compiles it, holding services declared with Symfony's PHP DSL. The
kernel keeps first say on every id it declares — core accessors,
`config/services.php`, module services, repositories — and only an id it does
not know reaches the Symfony container. Nothing already written changes.

The direction is deliberate. The other way round — Symfony in front, the
kernel reduced to a library of components — would cost every application a
kernel rewrite, because the pre-wired core services (session, router, entity manager, CSRF, serializer,
validator, exception handler, …) all have to be declared again in Symfony
terms. The fallback keeps that wiring and lets Symfony add what it is good
at: autowired trees, `load()` over a directory, tags and compiler passes.

Opting in is one line in the application factory, after the modules and
services are configured and before `boot()`:

```php
use Spline\Framework\DependencyInjection\Symfony\ContainerFactory;

$app->configureModules()
    ->configureServices($serviceConfigurator)
    ->configureContainer(new ContainerFactory())
    ->configureSecurity($securityConfigurator)
    ->boot();
```

`symfony/dependency-injection` is a suggested dependency: require it in the
application that opts in. An application that never calls
`configureContainer()` needs nothing.

### `config/container.php`

Plain Symfony. The kernel's services are already there to autowire (see the
bridge below), so a service directory can be loaded wholesale:

```php
// config/container.php
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure();

    $services->load('App\\Service\\', '../src/Service/');
    $services->load('App\\Controller\\', '../src/Controller/');
};
```

A controller the Symfony container knows is built there — autowired — the
moment a route names it, before the reflection fallback is considered. An
entry in `config/controllers.php` still wins: the explicit map is a decision,
not a default. A container-built controller extending `AbstractController`
receives the base services like any other.

### What the Symfony side sees of the kernel

The bridge registers, underneath whatever `container.php` and the modules
declared:

| Symfony id | Answered by |
|------------|-------------|
| every id the kernel declares (`EntityManagerInterface`, `SessionInterface`, each `config/services.php` and module id, each configured repository) | `$kernel->get($id)`, **non-shared** — the kernel decides sharing, so a Symfony service autowiring `ServerRequestInterface` sees the current request |
| every `#[Service]` accessor with a class return type (`thumbnailGenerator(): ThumbnailGenerator`) | that accessor, under the return type |
| `spline.kernel` | the kernel as a PSR-11 container — the escape hatch, never autowired by type |

The kernel is never registered under its own class or `AppInterface`; the rule
that the app is not an injectable dependency holds on both sides. A
definition in `container.php` with the same id as a bridged service replaces
it inside the Symfony graph only.

Parameters: `kernel.base_dir`, `kernel.var_dir`, `kernel.cache_dir`,
`kernel.environment`, `kernel.debug`, everything in the kernel's parameter bag,
and each module's configuration as `module.<name>` (the array) and
`module.<name>.<key>` (each scalar).

### Lifetime, reachability, compilation

- **One request.** `resetModules()` resets the Symfony container between
  requests under a worker runtime, so a Symfony service lives exactly as long
  as a `shared()` kernel service. A service holding per-request state needs
  nothing more.
- **Public by default.** Symfony makes services private and removes the
  unreferenced ones at compile time — but the kernel *fetches* by id. So every
  definition is made public (`PublicServicesPass`). `new ContainerFactory(public:
  false)` keeps Symfony's default for everything except controllers (tagged
  `spline.controller`, or named `*Controller`), for an application that fetches
  nothing else by id and wants the compiler's inlining. Fetching an id the
  compiler kept private then fails with a message that says so — mark it
  public, tag it, or go back to `public: true` — rather than a near-miss
  guess; and `getController()` refuses to rebuild such a controller by
  reflection behind its definition's back.
- **No cache to clear in dev.** Outside prod the compiled builder is the
  runtime container, rebuilt on every boot. In prod the container is dumped to
  `var/cache/prod/container/` once and loaded from there; `dump: true|false`
  forces either mode. A deploy that changes `config/container.php` or a
  module's definitions still clears `var/cache/prod/` as usual — with one
  guard: a hash of the resolved module set (each module's class and merged
  config) and of the kernel's parameter bag is written beside the dumped
  class, and a mismatch rebuilds the container in every environment. The
  kernel reads `config/modules.php` live on every boot; a stale dump could
  otherwise disagree with it about which modules exist. Parameters are in the
  hash for the same reason: `build()` copies the bag in and the compiler
  resolves every `%name%` into the dumped class, but a parameter is set in
  PHP, so there is no file for `ConfigCache` to stat.

  The hash is taken during `create()`, so it describes the bag the container
  was built from. A parameter set *after* `boot()` never reached the container
  and does not invalidate it either — which is what keeps a factory that sets
  one (for a reflection-autowired argument) from rebuilding the container on
  every boot. A parameter a `container.php` definition references as `%name%`
  has to exist before `boot()`, and `setParameter()` works there: the bag is
  created on first use and `boot()` does not replace it.

### Tags the framework owns

| Tag | Effect |
|-----|--------|
| `spline.controller` | Keeps the definition public under `public: false`, so `getController()` can fetch it — for a controller not named `*Controller`. |
| `spline.user_provider` | Elects the firewall's user provider inside the Symfony graph: `UserProviderPass` aliases `UserProviderInterface` to the tagged service and publishes it as `spline.user_provider`, so the application's `userProvider()` can be one line — `return $this->get('spline.user_provider')`. Exactly one tagged service; two fail at compile time, none leaves the bridged kernel provider in place. |
| `kernel.event_listener`, `kernel.event_subscriber` | Symfony's own, and they mean what they mean there. The factory registers `event_dispatcher` (aliased to the PSR-14, contracts and component `EventDispatcherInterface`s, as FrameworkBundle aliases them) unless `container.php` declares one, autoconfigures `#[AsEventListener]` into the first tag and `EventSubscriberInterface` into the second, and runs Symfony's `RegisterListenersPass` at `TYPE_BEFORE_REMOVING` over both. The kernel then dispatches its own events through that dispatcher. See [Events](events.md#listeners-the-container-wires). |

There is deliberately no `spline.command` tag: the console does not build the
container — see [Console](console.md#how-the-console-is-bootstrapped) for why
that isolation is kept.

### Which container declares what

`config/services.php` is the kernel's edge: closures over `App` accessors,
explicit, request-scoped by choice. `config/container.php` is for what wants
Symfony's compiler — autowired trees of plain services, tags and compiler
passes, definitions a bundle-shaped module ships. Both stay legible; the
line between them is whether a service wants the App's typed accessors or
Symfony's graph. A module can ship either half or both — see
[Modules as bundles](modules.md#modules-as-bundles).

