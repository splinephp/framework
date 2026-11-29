<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Spline\Framework\Attributes\Service;
use Spline\Framework\Debug\NullProfiler;
use Spline\Framework\Debug\ProfilerInterface;
use Spline\Framework\DependencyInjection\ContainerFactoryInterface;
use Spline\Framework\DependencyInjection\ParameterBag;
use Spline\Framework\Doctrine\EntityManagerFactory;
use Spline\Framework\Doctrine\Middleware\Debug\DebugStack;
use Spline\Framework\Event\EventConfigurator;
use Spline\Framework\Event\NullEventDispatcher;
use Spline\Framework\Exception\ExceptionHandler;
use Spline\Framework\Exception\ExceptionHandlerInterface;
use Spline\Framework\Http\RequestAdopter;
use Spline\Framework\Http\TrustedHosts;
use Spline\Framework\Inertia\InertiaModule;
use Spline\Framework\Inertia\InertiaRenderer;
use Spline\Framework\Inertia\InertiaRendererInterface;
use Spline\Framework\Module\ModuleInterface;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Routing\RouterInterface;
use Spline\Framework\Security\AccessControl\AccessDecisionEngine;
use Spline\Framework\Security\AuthenticationTrustResolver;
use Spline\Framework\Security\Csrf\CsrfTokenManager;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\RoleHierarchy;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Spline\Framework\Security\TokenUnserializer;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Framework\Template\Asset\AssetIntegrity;
use Spline\Framework\Template\Asset\AssetVersioningInterface;
use Spline\Framework\Template\Asset\NoVersioning;
use Spline\Http\Emitter;
use Spline\Http\EmitterInterface;
use Spline\Http\ServerRequest;
use Spline\Http\Stream;
use Spline\Http\Uri;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Abstract Kernel - Core framework container and request handler.
 *
 * RoadRunner Compatibility:
 * This class is designed to work with RoadRunner's worker model where the same
 * instance handles multiple requests. State management follows these principles:
 *
 * - Application-level state: Configuration, services (persist across requests)
 * - Request-level state: Controllers, request data, session (cleared after each request)
 * - Request-scoped instances are stored in ApplicationState and cleared automatically
 * - The handle() method creates fresh ApplicationState for each request
 * - Controller instances are cached per-request, not across requests
 * - The resolving stack empties with every resolution (finally-cleared), so
 *   no per-request resolution state survives into the next request
 *
 * The kernel keeps state, lifecycle and the service accessors; behavior is
 * composed from traits, one per concern: AppContainer (resolution and
 * parameters), AppControllers (controller wiring), AppEvents (event listener
 * wiring), AppModules (module lifecycle), AppRouting (router and URLs),
 * AppSecurity (auth flow and firewall configuration). Every property the
 * traits touch is declared here.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
abstract class Kernel implements AppInterface
{
    use AppContainer;
    use AppControllers;
    use AppEvents;
    use AppModules;
    use AppRouting;
    use AppSecurity;

    public const VERSION = 'dev';

    // Core
    public protected(set) string $baseDir;
    protected ?string $varDir = null;
    public protected(set) LoaderInterface $routeLoader;
    protected LoggerInterface $logger;
    /** @var array<string, \Closure> */
    protected array $authenticators = [];

    /** @var array<class-string, array<int|string, mixed>> */
    protected array $controllers = [];

    /** Listeners for the kernel's own dispatcher; see {@see AppEvents}. */
    protected ?EventConfigurator $eventConfigurator = null;

    /** @var array<string, array{event: string, listener: array{0: class-string, 1: string}, priority: int}>|null */
    protected ?array $listenerMap = null;

    /** Whether the modules' listeners have been folded into the configurator. */
    protected bool $eventListenersResolved = false;

    /**
     * The loaders `EventConfigurator::import()` can name a type from — the
     * event counterpart of {@see $routeLoader}. Null uses the framework's.
     */
    protected ?LoaderInterface $listenerLoader = null;

    /** @var array<string, string> */
    protected array $fileMap = [];

    /** @var array<string, object> Shared services and seeded objects; REQUEST-MUTABLE, dropped by resetServiceInstances() */
    protected array $instances = [];

    // Lazily instantiated dependencies
    protected ?EmitterInterface $emitter = null;
    protected ?Environment $environment = null;
    protected ?EntityManagerFactory $entityManagerFactory = null;
    protected ?ExceptionHandlerInterface $exceptionHandler = null;
    protected ?ParameterResolverInterface $parameterResolver = null;
    protected ?PrepareResponseInterface $prepareResponse = null;
    protected ?RouterInterface $router = null;
    protected ?SerializerInterface $serializer = null;
    protected ?ValidatorInterface $validator = null;
    /** Lazily created, so a parameter can be set before boot(). */
    protected ?ParameterBag $parameterBag = null;

    // Container: CONFIGURATION
    // Written by the configure* methods before boot(), read afterwards.

    /** @var array<class-string, \Closure> */
    protected array $interfaceMap = [];
    /** @var array<string, \Closure> Definitions from config/services.php via configureServices() */
    protected array $services = [];
    /** @var list<ModuleInterface> Modules from config/modules.php via configureModules() */
    protected array $modules = [];
    /** @var array<string, string> Service id => module name, for diagnostics on module-registered ids; an id the application declared last has no entry */
    protected array $serviceProvenance = [];
    /** @var array<string, string> Alias id => the id it resolves through, as declared with ServiceConfigurator::alias() */
    protected array $serviceAliases = [];
    /** @var array<string, list<string>> Service id => the earlier declarations it replaced, oldest first, for debug:container */
    protected array $serviceOverrides = [];
    /** @var array<string, string> Deprecated service id => message, triggered once per process on first resolve */
    protected array $deprecatedServices = [];
    /** @var array<string, true> Service ids resolved once per request, cached in the instance table */
    protected array $sharedServices = [];
    /** @var array<class-string, class-string> Repository => entity from config/repositories.php via configureRepositories(); empty means none was declared, not that there are none */
    protected array $declaredRepositories = [];
    private ?ContainerInterface $fallbackContainer = null;
    /** Builds the fallback container during boot(), when set by configureContainer() */
    private ?ContainerFactoryInterface $containerFactory = null;
    /** Whether an undeclared, instantiable class is built from its constructor types — see configureAutowiring() */
    private bool $autowire = false;

    // Container: MEMO
    // Derived/reflection results valid for the process.

    /** @var array<string, true>|null Methods injectable via '@name' — the #[Service] allowlist */
    protected ?array $serviceMethods = null;
    /** @var array<class-string, class-string>|null Repository => entity, as declared or else discovered from the mapping metadata */
    protected ?array $repositories = null;
    /** @var array<string, list<array{name: string, service?: string, value?: mixed}>|null> Constructor plans by class; null marks a class that cannot be autowired */
    private array $autowirePlans = [];
    /** @var array<string, string> Why a class could not be autowired, for the not-found message */
    private array $autowireRefusals = [];

    // Container: PROCESS STATE
    // Deliberately retained process-lifetime bookkeeping.

    /** @var array<string, true> Deprecated ids already warned about; clearing this re-warns every request */
    private array $triggeredDeprecations = [];

    // Container: REQUEST-MUTABLE
    // Reset between requests; $instances above is the other one.

    /** @var list<callable(bool): void> One-shot reset callbacks registered by service factories; run and cleared by resetModules() */
    private array $resetCallbacks = [];

    // Container: SCRATCH
    // Valid only during a single resolve().

    /** @var array<string, true> Ids currently being resolved, in resolution order — powers circular-chain errors */
    private array $resolvingStack = [];

    // Security components
    /** @var array<string, array<string, mixed>> */
    protected array $firewallConfig = [];

    /** @var list<array<string, mixed>>|null */
    public ?array $accessControlRules = null;
    public protected(set) ?RoleHierarchy $roleHierarchy = null;
    protected bool $denyUnmatchedAccess = false;
    protected ?AccessDecisionEngine $accessDecisionEngine = null;
    /** Seconds a login counts as recent / very recent; see IS_AUTHENTICATED_RECENTLY */
    protected int $recentAuthenticationLifetime = AuthenticationTrustResolver::DEFAULT_RECENT_LIFETIME;
    protected int $veryRecentAuthenticationLifetime = AuthenticationTrustResolver::DEFAULT_VERY_RECENT_LIFETIME;

    // Sessions: process-level choices the per-request state is built with
    protected ?SessionConfiguration $sessionConfiguration = null;
    protected ?\SessionHandlerInterface $sessionHandler = null;

    // Request-scoped state (created per request in handle())
    protected ?ApplicationStateInterface $state = null;
    /** The last request adoptRequest() received, and the spline/http copy it returned */
    private ?ServerRequestInterface $adoptedFrom = null;
    private ?ServerRequestInterface $adoptedTo = null;
    public protected(set) DebugStack $debugStack;
    /** Timeline of the request: the kernel records its own phases, a profiler reads them */
    protected ?Stopwatch $stopwatch = null;
    /** The profiling seam; NullProfiler until config/services.php or a module declares one */
    protected ?ProfilerInterface $profiler = null;
    /** The notification seam; NullEventDispatcher until config/services.php declares one or setEventDispatcher() runs */
    protected ?EventDispatcherInterface $eventDispatcher = null;
    /** The kernel event currently being dispatched, if any — the re-entrancy guard in notify() */
    private ?string $notifying = null;

    // Rate limiting: limiters declared in config/security.php, built on first use
    /** @var array<string, array<string, mixed>> Limiter name => symfony/rate-limiter options */
    protected array $rateLimiterConfig = [];
    /** @var array<string, RateLimiterFactory> Built once per worker */
    private array $rateLimiterFactories = [];
    protected ?StorageInterface $rateLimiterStorage = null;
    protected ?LockFactory $lockFactory = null;

    // Assets: the web root, and how templates version and sign what they render
    protected ?string $publicDir = null;
    protected ?AssetVersioningInterface $assetVersioning = null;
    protected ?AssetIntegrity $assetIntegrity = null;

    // Router configuration
    /** @var array<string, mixed> */
    protected array $routerOptions = [];
    protected mixed $routeResource = null;
    /** Built from the "trusted_hosts" router option; see AppRouting::trustedHosts() */
    protected ?TrustedHosts $trustedHosts = null;

    public function boot(): static
    {
        // Dev throws warnings as exceptions; prod forces display_errors off for
        // web SAPIs. Test is left alone so PHPUnit keeps its own error handling.
        if ($this->environment()->isDev()) {
            Debug::enable();
        } elseif ($this->environment()->isProd()) {
            Debug::harden();
        }

        // Not re-created: what was set before boot() is what a container
        // definition resolving '%name%' sees, and what manifestHash() hashes.
        $this->parameterBag ??= new ParameterBag();
        // Query origins cost a backtrace per query: dev only.
        $this->debugStack = new DebugStack(collectOrigin: $this->environment()->isDev());
        $this->routeResource = 'routes.php';
        // The kernel wires its own core services; config/services.php and
        // modules supply the rest.
        $this->interfaceMap = $this->coreServices();

        // Every environment caches; `debug` decides whether that cache is
        // checked for staleness. Only prod skips the check, so a route change
        // in dev or test is picked up without clearing anything.
        $this->setRouterOptions([
            'cache_dir' => $this->cacheDir().'/router',
            'debug' => !$this->environment()->isProd(),
            'resource_type' => null,
            'strict_requirements' => true,
        ]);

        // Every '@' reference in the controller map (application and modules
        // alike) must name a #[Service] method — checked here so all mistakes
        // surface at boot, not one request at a time.
        $this->validateControllerDependencies();

        // Modules boot last, once the kernel's own setup is in place, so their
        // boot() can reach core services. Each module's merged config is
        // published as the "module.<name>" parameter first.
        foreach ($this->modules as $module) {
            $this->getParameterBag()->set('module.'.$module->name(), $module->config());
        }

        // The optional second container is built here, not in
        // configureContainer(): it reads the parameter bag and the module
        // parameters, which only exist now, and a module's boot() below may
        // already reach into it.
        if (null !== $this->containerFactory) {
            $this->setFallbackContainer($this->containerFactory->create($this));
        }

        foreach ($this->modules as $module) {
            $module->boot($this);
        }

        // Lock the token unserialize whitelist. Consumers register their User
        // entity (and other token-nested classes) before calling boot(); after
        // this point no further classes can be added, narrowing the gadget
        // surface in case post-boot code is ever loaded with attacker control.
        // Modules may still register classes from boot(), which runs above.
        TokenUnserializer::freeze();

        return $this;
    }

    /**
     * Opt in to a second container behind this one — the Symfony container,
     * through {@see \Spline\Framework\DependencyInjection\Symfony\ContainerFactory},
     * or any PSR-11 container a factory adapts.
     *
     * The kernel keeps answering every id it declares itself; only an id it
     * does not know reaches the fallback. Call before boot(), after
     * configureModules() and configureServices(): the factory runs during
     * boot() so it can see the finished declarations, the parameter bag and
     * each module's published configuration.
     */
    public function configureContainer(ContainerFactoryInterface $factory): static
    {
        $this->containerFactory = $factory;

        return $this;
    }

    /**
     * The modules loaded by configureModules(), in manifest order.
     *
     * @return list<ModuleInterface>
     */
    public function modules(): array
    {
        return $this->modules;
    }

    /**
     * Every id this container answers by its own declarations: the core
     * services, config/services.php and module definitions, the configured
     * repositories. What a container behind this one
     * needs in order to expose the kernel's services to its own graph.
     *
     * Repositories discovered lazily from the entity metadata are not listed
     * — that would build the entity manager at boot — so a fallback container
     * reaches them through EntityManagerInterface instead.
     *
     * @return list<string>
     */
    public function declaredServiceIds(): array
    {
        return array_values(array_unique([
            ...array_keys($this->services),
            ...array_keys($this->interfaceMap),
            ...array_keys($this->declaredRepositories),
        ]));
    }

    /**
     * The #[Service] accessors on this application whose return type is a
     * class or interface not already declared as a service id, keyed by that
     * type: `[ThumbnailGenerator::class => 'thumbnailGenerator']`. A fallback
     * container registers each under its type so the accessor answers an
     * autowired argument, the way the '@method' controller form does here.
     *
     * @return array<class-string, string>
     */
    public function serviceAccessors(): array
    {
        $declared = array_fill_keys($this->declaredServiceIds(), true);
        $accessors = [];

        foreach (array_keys($this->serviceMethods()) as $method) {
            $type = (new \ReflectionMethod($this, $method))->getReturnType();

            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            /** @var class-string $name */
            $name = $type->getName();

            if (!isset($declared[$name]) && !isset($accessors[$name]) && !$this->isKernelClass($name)) {
                $accessors[$name] = $method;
            }
        }

        return $accessors;
    }

    // ============================================================================
    // ABSTRACT — implement in your concrete application class
    // ============================================================================

    abstract public function handle(ServerRequestInterface $request): ResponseInterface;

    abstract public function reset(): void;

    #[Service]
    abstract public function serializer(): SerializerInterface;

    #[Service]
    abstract public function parameterResolver(): ParameterResolverInterface;

    #[Service]
    abstract public function validator(): ValidatorInterface;

    #[Service]
    abstract public function userProvider(): UserProviderInterface;

    // ============================================================================
    // CORE SERVICE ACCESSORS (can be overridden)
    // ============================================================================

    #[Service]
    public function emitter(): EmitterInterface
    {
        return $this->emitter ??= new Emitter();
    }

    /**
     * The writable runtime directory. Defaults to $baseDir/var.
     */
    public function varDir(): string
    {
        return $this->varDir ??= $this->baseDir.'/var';
    }

    /**
     * The web root: where root-relative asset paths resolve. `public` under
     * the base directory unless {@see setPublicDir()} says otherwise.
     */
    public function publicDir(): string
    {
        return $this->publicDir ??= $this->baseDir.'/public';
    }

    public function setPublicDir(string $publicDir): static
    {
        $this->publicDir = rtrim($publicDir, '/');

        return $this;
    }

    /**
     * How templates turn a queued asset path into the one the browser
     * fetches. None unless the application declares
     * {@see AssetVersioningInterface} in config/services.php:
     *
     *     ->set(AssetVersioningInterface::class, fn (App $app) => new FileHashVersioning($app->publicDir()))
     *
     * Hand it to {@see \Spline\Framework\Resolver\TemplateResolver} and to
     * any Template built by hand.
     */
    #[Service]
    public function assetVersioning(): AssetVersioningInterface
    {
        return $this->assetVersioning ??= isset($this->services[AssetVersioningInterface::class])
            ? $this->get(AssetVersioningInterface::class, AssetVersioningInterface::class)
            : new NoVersioning();
    }

    /**
     * The Subresource Integrity map templates render from: what
     * `assets:sri` wrote to config/sri.php, or an explicit
     * {@see AssetIntegrity} declared in config/services.php. Empty when
     * neither exists.
     */
    #[Service]
    public function assetIntegrity(): AssetIntegrity
    {
        return $this->assetIntegrity ??= isset($this->services[AssetIntegrity::class])
            ? $this->get(AssetIntegrity::class, AssetIntegrity::class)
            : AssetIntegrity::fromFile($this->baseDir.'/config/sri.php');
    }

    /**
     * The cache directory, namespaced by environment (var/cache/prod,
     * var/cache/dev, …) so switching APP_ENV on one machine can never serve a
     * cache built by another environment.
     */
    public function cacheDir(): string
    {
        return $this->varDir().'/cache/'.$this->environment()->value;
    }

    /**
     * Point sessions, caches and proxies at a different writable directory.
     *
     * Must be called before the first request is handled.
     */
    public function setVarDir(string $varDir): static
    {
        $this->varDir = rtrim($varDir, '/');

        return $this;
    }

    #[Service]
    public function environment(): Environment
    {
        return $this->environment ??= Environment::from(env('APP_ENV', 'prod'));
    }

    #[Service]
    public function entityManager(): EntityManagerInterface
    {
        return $this->entityManagerFactory()->get();
    }

    private function entityManagerFactory(): EntityManagerFactory
    {
        return $this->entityManagerFactory ??= new EntityManagerFactory(
            baseDir: $this->baseDir,
            environment: $this->environment(),
            configuratorFactory: function ($configurator): void {
                // Guarded at the read, the way Symfony's compiled container
                // reads its own fileMap: without this, a host that never mapped the file
                // gets "Undefined array key" and a fatal `require ''`
                // instead of the name of what it left out.
                if (!isset($this->fileMap['doctrine'])) {
                    throw new \LogicException('The database needs its Doctrine configuration: pass a "doctrine" entry in the kernel\'s $fileMap, pointing at the file that returns the configurator closure (config/doctrine.php).');
                }

                $closure = require $this->fileMap['doctrine'];
                $closure($configurator);
            },
            debugStack: $this->debugStack,
            varDir: $this->varDir(),
        );
    }

    #[Service]
    public function exceptionHandler(): ExceptionHandlerInterface
    {
        return $this->exceptionHandler ??= $this->configureExceptionHandler(new ExceptionHandler(
            $this->environment(),
            $this->logger ?? null,
            $this->eventDispatcher(),
        ));
    }

    /**
     * Adjust the exception handler before its first use — register the
     * application's own exception mappings and formatters, or return a
     * decorator around it. Called once, lazily, from exceptionHandler(); the
     * returned instance is the one every request uses.
     *
     * The default keeps the kernel's handler as built.
     */
    protected function configureExceptionHandler(ExceptionHandlerInterface $handler): ExceptionHandlerInterface
    {
        return $handler;
    }

    #[Service]
    public function logger(): LoggerInterface
    {
        return $this->logger;
    }

    #[Service]
    public function prepareResponse(): PrepareResponseInterface
    {
        return $this->prepareResponse ??= new PrepareResponse($this->profiler(), $this->eventDispatcher());
    }

    /**
     * The notification seam: where the kernel says what just happened.
     *
     * A PSR-14 dispatcher — Symfony's, or any other — that the application
     * declares as {@see EventDispatcherInterface} in config/services.php, or
     * installs with {@see setEventDispatcher()}; a NullEventDispatcher until
     * then, so dispatching costs nothing for an application that listens to
     * nothing. One instance serves every request of the worker: listeners
     * are process-level wiring, like routes.
     *
     * An application running the Symfony container layer gets a third
     * source, between those two: that container declares `event_dispatcher`
     * and Symfony's RegisterListenersPass has already wired every listener
     * tagged there or carrying {@see AsEventListener} onto it. An explicit
     * declaration in config/services.php still wins, so an application can
     * take the dispatcher back.
     *
     * The events are notifications, not hooks. Each is dispatched after the
     * state it reports is committed — the session saved, the row flushed —
     * and nothing a listener does changes what the kernel decides next; see
     * {@see notify()}. The catalogue is under `Spline\Framework\Event`.
     */
    #[Service]
    public function eventDispatcher(): EventDispatcherInterface
    {
        if (null !== $this->eventDispatcher) {
            return $this->eventDispatcher;
        }

        // Only an explicit declaration counts, for the same reason as
        // sessionConfiguration(): has() would answer for the fallback
        // container's bridge of this accessor and recurse.
        if (isset($this->services[EventDispatcherInterface::class])) {
            return $this->eventDispatcher = $this->get(EventDispatcherInterface::class, EventDispatcherInterface::class);
        }

        // 'event_dispatcher' is the container's own id, never a bridged one:
        // the bridge only registers ids the kernel declares, and the kernel
        // declares this one under the interface. So asking cannot come back
        // here, and what comes back carries the listeners the pass wired.
        //
        // Deliberately not memoised: resetModules() drops this service
        // between requests, so a kernel holding the first instance would
        // dispatch into one nothing else can reach. Asking every time also
        // keeps listeners request-scoped, since optimizeListeners() pins
        // each resolved instance for the dispatcher's life.
        if ($this->fallbackHas(ContainerFactoryInterface::DISPATCHER_ID)) {
            $dispatcher = $this->fallbackContainer->get(ContainerFactoryInterface::DISPATCHER_ID);

            if ($dispatcher instanceof EventDispatcherInterface) {
                return $dispatcher;
            }
        }

        // Nothing declared a dispatcher, but something declared listeners:
        // they need one to be wired onto. With neither, the null dispatcher
        // stays, and dispatching stays free.
        $dispatcher = [] === $this->listenerMap() && [] === $this->eventConfiguration()->getCallables()
            ? new NullEventDispatcher()
            : new EventDispatcher();

        // Assigned before wiring: building a listener is deferred to dispatch
        // time, but reading config/events.php is not, and that file is
        // allowed to reach back into the app.
        $this->eventDispatcher = $dispatcher;
        $this->registerListeners($dispatcher);

        return $dispatcher;
    }

    /**
     * Install the dispatcher. Modules call this from boot(); the application
     * factory can call it after boot(). Takes effect for the next request.
     */
    public function setEventDispatcher(EventDispatcherInterface $eventDispatcher): static
    {
        $this->eventDispatcher = $eventDispatcher;
        // Both captured the previous dispatcher; rebuild lazily.
        $this->prepareResponse = null;
        $this->exceptionHandler = null;

        return $this;
    }

    /**
     * The factory for a rate limiter declared with
     * {@see \Spline\Framework\Security\SecurityConfigurator::rateLimiter()}.
     *
     * `create($key)` on it gives the limiter for one client — one address,
     * one user — and `consume()` on that decides. The kernel uses it for a
     * firewall's `rate_limit` and a route's `#[RateLimit]`; application code
     * uses it for anything else worth throttling (a password-reset mail, an
     * export), keyed however makes sense there.
     *
     * Built once per worker over {@see rateLimiterStorage()} and
     * {@see LockFactory()}. An undeclared name is a wiring bug and throws.
     */
    #[Service]
    public function rateLimiter(string $name): RateLimiterFactory
    {
        if (isset($this->rateLimiterFactories[$name])) {
            return $this->rateLimiterFactories[$name];
        }

        if (!isset($this->rateLimiterConfig[$name])) {
            throw new \LogicException(sprintf('No rate limiter named "%s" is declared. Declare it with $security->rateLimiter(\'%s\', [...]) in config/security.php%s.', $name, $name, [] === $this->rateLimiterConfig ? '' : sprintf(' (declared: "%s")', implode('", "', array_keys($this->rateLimiterConfig)))));
        }

        return $this->rateLimiterFactories[$name] = new RateLimiterFactory(
            ['id' => $name] + $this->rateLimiterConfig[$name],
            $this->rateLimiterStorage(),
            $this->lockFactory(),
        );
    }

    /**
     * Where limiter windows are counted. A cache pool on disk under
     * var/cache/<env>/rate_limiter unless the application declares
     * symfony/rate-limiter's {@see StorageInterface} in config/services.php
     * — `new CacheStorage(new RedisAdapter(...))` once one server is not
     * enough, since a per-server file count lets each server admit the
     * full limit.
     */
    #[Service]
    public function rateLimiterStorage(): StorageInterface
    {
        return $this->rateLimiterStorage ??= isset($this->services[StorageInterface::class])
            ? $this->get(StorageInterface::class, StorageInterface::class)
            : new CacheStorage(new FilesystemAdapter('rate_limiter', 0, $this->cacheDir()));
    }

    /**
     * Replace the storage, and forget the factories built over the old one.
     * Tests give each case a fresh InMemoryStorage this way.
     */
    public function setRateLimiterStorage(StorageInterface $storage): static
    {
        $this->rateLimiterStorage = $storage;
        $this->rateLimiterFactories = [];

        return $this;
    }

    /**
     * The lock factory the rate limiters serialise their read-modify-write
     * through. A flock store under var/lock unless the application declares
     * symfony/lock's {@see LockFactory} in config/services.php; pair a shared
     * limiter storage with a shared lock store (Redis for both), or the lock
     * protects nothing across servers.
     */
    #[Service]
    public function lockFactory(): LockFactory
    {
        return $this->lockFactory ??= isset($this->services[LockFactory::class])
            ? $this->get(LockFactory::class, LockFactory::class)
            : new LockFactory(new FlockStore($this->varDir().'/lock'));
    }

    /**
     * Dispatch a notification from the kernel's own flow.
     *
     * Two rules make these notifications rather than infrastructure, and
     * both are enforced here rather than left to discipline:
     *
     * - A listener that throws is logged and otherwise ignored: the login
     *   that just succeeded, the logout that just completed, must not be
     *   turned into a 500 by the mail server being down. The kernel has
     *   already decided and is only saying so.
     * - A kernel event cannot be dispatched from inside another's listener.
     *   A listener on UserLoggedInEvent that calls logout() would dispatch
     *   UserLoggedOutEvent, whose listener could log in again — the
     *   circular flow an event bus invites. The nested notification is
     *   refused and logged as an error naming both events, so such a cycle
     *   cannot exist by construction. Listeners observe the kernel; they do
     *   not drive it.
     *
     * Neither rule covers application code that calls the dispatcher
     * directly for its own events: that code chooses its own policy, and
     * should not be routing one service's calls to another through events
     * at all — services call services, in config/services.php, where the
     * graph can be read.
     */
    public function notify(object $event): void
    {
        if (null !== $this->notifying) {
            $this->logger->error('A kernel event was dispatched from inside a listener and refused: listeners observe the kernel, they do not drive it.', [
                'event' => $event::class,
                'while_dispatching' => $this->notifying,
            ]);

            return;
        }

        $this->notifying = $event::class;

        try {
            $this->eventDispatcher()->dispatch($event);
        } catch (\Throwable $e) {
            $this->logger->error('An event listener failed; the request continues.', [
                'event' => $event::class,
                'exception' => $e,
            ]);
        } finally {
            $this->notifying = null;
        }
    }

    /**
     * The request timeline. The kernel starts and stops an event around each
     * phase it owns — security.session, security.authenticate, routing,
     * security.access_control, controller — and a profiler reads the events;
     * application code may add its own around anything it wants to see there.
     * Reset between requests by resetModules().
     */
    #[Service]
    public function stopwatch(): Stopwatch
    {
        return $this->stopwatch ??= new Stopwatch(true);
    }

    /**
     * The profiler the response goes through at the end of every request:
     * a NullProfiler until the application (or a module, from boot()) installs
     * one with setProfiler(), or the App overrides this accessor. Like every
     * core accessor, a config/services.php entry for ProfilerInterface changes
     * what get() hands to controllers, not what the kernel itself calls.
     */
    #[Service]
    public function profiler(): ProfilerInterface
    {
        return $this->profiler ??= new NullProfiler();
    }

    /**
     * Install the profiler. Modules call this from boot(); the application
     * factory can call it after boot(). Takes effect for the next request.
     */
    public function setProfiler(ProfilerInterface $profiler): static
    {
        $this->profiler = $profiler;
        // The response preparer captured the previous profiler; rebuild lazily.
        $this->prepareResponse = null;

        return $this;
    }

    /**
     * How the session cookie is issued: name, flags, lifetime. The default
     * takes the Secure flag from `COOKIE_SECURE` once per process; declare
     * {@see SessionConfiguration} in config/services.php to change anything.
     */
    #[Service]
    public function sessionConfiguration(): SessionConfiguration
    {
        // Only an explicit declaration counts. has() would also answer for
        // the fallback container's bridge of this very accessor, and recurse.
        return $this->sessionConfiguration ??= isset($this->services[SessionConfiguration::class])
            ? $this->get(SessionConfiguration::class, SessionConfiguration::class)
            : SessionConfiguration::fromEnvironment();
    }

    /**
     * Where session data is stored. PHP's file handler under var/sessions
     * unless the application declares {@see \SessionHandlerInterface} in
     * config/services.php — Symfony's RedisSessionHandler, PdoSessionHandler
     * or any other. One instance serves every request of the worker, so a
     * handler may hold its connection open.
     */
    #[Service]
    public function sessionHandler(): \SessionHandlerInterface
    {
        return $this->sessionHandler ??= isset($this->services[\SessionHandlerInterface::class])
            ? $this->get(\SessionHandlerInterface::class, \SessionHandlerInterface::class)
            : new NativeFileSessionHandler($this->varDir().'/sessions');
    }

    #[Service]
    public function session(): FlashBagAwareSessionInterface
    {
        if (null === $this->state) {
            throw new \RuntimeException('Session is not available. ApplicationState must be initialized by handling a request first.');
        }

        return $this->state->getSession();
    }

    #[Service]
    public function tokenStorage(): TokenStorageInterface
    {
        if (null === $this->state) {
            throw new \RuntimeException('TokenStorage is not available. ApplicationState must be initialized by handling a request first.');
        }

        return $this->state->getTokenStorage();
    }

    /**
     * The manager is a thin stateless wrapper over the session (tokens live in
     * the session itself), so constructing one per call is safe in long-running
     * workers — no request-scoped state is cached across requests. Applications
     * that want a memoized instance override this and reset it themselves.
     */
    #[Service]
    public function csrfTokenManager(): CsrfTokenManagerInterface
    {
        return new CsrfTokenManager($this->session());
    }

    /**
     * What finishes the Inertia pages controllers return: the host wires it
     * by listing {@see InertiaModule} in config/modules.php, or by declaring
     * {@see InertiaRendererInterface} in config/services.php — its own
     * renderer, or a decorator around the module's.
     *
     * Both ids answer: the module registers the shipped renderer under its
     * own class and aliases the interface to it, so an application that
     * declares either one is the one that wins.
     */
    #[Service]
    public function inertia(): InertiaRendererInterface
    {
        $id = $this->has(InertiaRendererInterface::class) ? InertiaRendererInterface::class : InertiaRenderer::class;

        if (!$this->has($id)) {
            throw new \LogicException(sprintf('A controller returned an Inertia page, but Inertia is not wired: list %s in config/modules.php, or declare %s in config/services.php.', InertiaModule::class, InertiaRendererInterface::class));
        }

        return $this->get($id, InertiaRendererInterface::class);
    }

    // ============================================================================
    // STATE MANAGEMENT
    // ============================================================================

    /**
     * Prime request-scoped state with a synthetic request, for callers that
     * need the container (e.g. getController()) outside of a real HTTP
     * request/response cycle — CLI commands and test suites.
     *
     * Idempotent: a request already primed by handle() (or a prior call) is
     * left untouched.
     */
    public function initializeConsoleState(): static
    {
        if (null === $this->state) {
            $request = new ServerRequest(
                method: 'GET',
                uri: new Uri('http://127.0.0.1'),
                headers: [],
                body: Stream::create(''),
                version: '1.1',
                serverParams: [
                    'HTTP_HOST' => '127.0.0.1',
                    'REQUEST_METHOD' => 'GET',
                    'REQUEST_URI' => '/',
                    'SERVER_PROTOCOL' => 'HTTP/1.1',
                ]
            );

            $this->state = $this->newState($request);
        }

        return $this;
    }

    /**
     * Build the request-scoped state for an incoming request.
     *
     * This is the intended first step of handle(): the request's Host header is
     * checked against the trusted-hosts allowlist *before* the state exists, so
     * an untrusted host is rejected (400) without ever being copied into the
     * base URL that url(), templates and absolute route generation build on.
     *
     *     public function handle(ServerRequestInterface $request): ResponseInterface
     *     {
     *         $this->state?->reset();
     *         try {
     *             $this->state = $this->createState($request);
     *             $response = $this->handleAuthentication($request);
     *         } catch (\Throwable $e) {
     *             $response = $this->exceptionHandler()->handle($e, $request);
     *         }
     *         ...
     *     }
     *
     * @throws \Spline\Framework\Exception\UntrustedHostException
     */
    protected function createState(ServerRequestInterface $request): ApplicationStateInterface
    {
        $this->assertTrustedHost($request);

        // The timeline is request-scoped like the state: a new request starts
        // it empty, whether the runtime called reset() in between.
        $this->stopwatch?->reset();

        return $this->newState($this->adoptRequest($request));
    }

    /**
     * The incoming request as a spline/http ServerRequest, so JSON bodies are
     * parsed the same way whichever PSR-7 implementation built it.
     *
     * createState() and handleAuthentication() both receive the request the
     * runtime handed to handle(); the last adoption is remembered so the two
     * agree on one object instead of copying it twice.
     *
     * @see RequestAdopter
     */
    protected function adoptRequest(ServerRequestInterface $request): ServerRequestInterface
    {
        if ($request === $this->adoptedFrom && null !== $this->adoptedTo) {
            return $this->adoptedTo;
        }

        $this->adoptedFrom = $request;
        $this->adoptedTo = RequestAdopter::adopt($request);

        return $this->adoptedTo;
    }

    private function newState(ServerRequestInterface $request): ApplicationState
    {
        return new ApplicationState(
            $request,
            $this->baseDir,
            $this->firewallConfig,
            $this->varDir(),
            $this->sessionConfiguration(),
            $this->sessionHandler(),
        );
    }

    public function getState(): ?ApplicationStateInterface
    {
        return $this->state;
    }

    /**
     * Request-scoped state, which only exists once a request is being handled.
     *
     * @throws \LogicException when called outside a request
     */
    protected function state(): ApplicationStateInterface
    {
        if (null === $this->state) {
            throw new \LogicException('No request-scoped state is available. Call handle() or initializeConsoleState() first.');
        }

        return $this->state;
    }

    public function request(): ServerRequestInterface
    {
        return $this->state()->getRequest();
    }

    public function setRequest(ServerRequestInterface $request): self
    {
        $this->state()->setRequest($request);

        return $this;
    }
}
