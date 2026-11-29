<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Debug\ProfilerInterface;
use Spline\Framework\DependencyInjection\ContainerFactoryInterface;
use Spline\Framework\DependencyInjection\ParameterBag;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\DependencyInjection\ServiceDescription;
use Spline\Framework\Doctrine\Middleware\Debug\DebugStack;
use Spline\Framework\Exception\NotFoundException;
use Spline\Framework\Exception\UnresolvableServiceException;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Routing\RouterInterface;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\SessionIdleStatus;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Spline\Framework\Security\User\UserChecker;
use Spline\Framework\Security\User\UserCheckerInterface;
use Spline\Framework\Security\User\UserPasswordHasher;
use Spline\Framework\Security\User\UserPasswordHasherInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Http\Factory\Psr17Factory;
use Spline\Http\Response;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The container half of the kernel: service resolution with circular-chain
 * and did-you-mean diagnostics, repositories, and parameters.
 *
 * Behavior only: every property this trait touches is declared on {@see Kernel},
 * which composes it.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
trait AppContainer
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Exception
     * @throws DbalException
     */
    public function get(string $id, ?string $interface = null): mixed
    {
        return $this->resolve($id, $interface, []);
    }

    /**
     * Apply the service definitions declared in config/services.php.
     *
     * Definitions take precedence over everything else in the container, so an
     * application can override a kernel core service by re-declaring its id.
     * Call before boot(), alongside configureSecurity().
     */
    public function configureServices(ServiceConfigurator $configurator): static
    {
        return $this->applyServices($configurator, []);
    }

    /**
     * Merge a configurator's definitions over the ones already declared.
     *
     * @param array<string, string>       $provenance id => the module that declared it; an id not listed is the application's
     * @param array<string, list<string>> $replaced   id => declarations already replaced inside $configurator (one module over another)
     */
    private function applyServices(ServiceConfigurator $configurator, array $provenance, array $replaced = []): static
    {
        // Who owned each id before this call and who owns it now, so
        // debug:container can say what an id overrode, and a did-you-mean
        // never credits a module with an id the application took over.
        foreach (array_keys($configurator->definitions) as $id) {
            $history = $this->serviceOverrides[$id] ?? [];
            if (isset($this->services[$id])) {
                $history[] = self::declarerLabel($this->serviceProvenance[$id] ?? null);
            }
            $history = [...$history, ...($replaced[$id] ?? [])];
            if ([] !== $history) {
                $this->serviceOverrides[$id] = $history;
            }

            if (isset($provenance[$id])) {
                $this->serviceProvenance[$id] = $provenance[$id];
            } else {
                unset($this->serviceProvenance[$id]);
            }

            unset($this->serviceAliases[$id]);
        }
        $this->serviceAliases = $configurator->aliases + $this->serviceAliases;

        // A redeclared id takes the new definition's lifetime and status, not
        // a union of both: an application that answers a module's shared()
        // id with set() gets a fresh object per resolve, and a deprecation a
        // module attached to an id the application now owns no longer fires.
        foreach (array_keys($configurator->definitions) as $id) {
            unset($this->sharedServices[$id], $this->deprecatedServices[$id], $this->instances[$id]);
        }

        // The session handler and configuration are read once and kept for
        // the process; a redeclaration is a new choice, so forget the old one.
        // The next request's state is built with it (the current one keeps
        // the session it already opened).
        if (isset($configurator->definitions[\SessionHandlerInterface::class])) {
            $this->sessionHandler = null;
        }
        if (isset($configurator->definitions[SessionConfiguration::class])) {
            $this->sessionConfiguration = null;
        }

        $this->services = $configurator->definitions + $this->services;
        $this->sharedServices = $configurator->shared + $this->sharedServices;
        $this->deprecatedServices = $configurator->deprecated + $this->deprecatedServices;

        return $this;
    }

    /**
     * How a declaration is named in an override history: `module "blog"`, or
     * `application` for config/services.php.
     */
    private static function declarerLabel(?string $module): string
    {
        return null === $module ? ServiceDescription::SOURCE_APPLICATION : sprintf('module "%s"', $module);
    }

    /**
     * Build undeclared services from their constructor types.
     *
     * Off by default: the container answers declared ids only, and an unknown
     * id is a wiring mistake reported with near-misses. Switched on, an id
     * that names an instantiable class — and that no declaration, core
     * service, repository or fallback container answers — is constructed
     * with each constructor parameter resolved by its class type through
     * this container, or given its default when the container has nothing
     * for it. The plan is reflected once per class per process and kept, so
     * the cost after the first resolve is the constructor call. Autowired
     * services are built on every get(), like set(); declare an id with
     * shared() when one object per request matters.
     *
     * A package's services, with fully typed constructors, then need no
     * definition at all; the application's own wiring stays explicit, as
     * `#[Service]` accessors and config/services.php.
     */
    public function configureAutowiring(bool $enabled = true): static
    {
        $this->autowire = $enabled;
        $this->autowirePlans = [];

        return $this;
    }

    /**
     * Core services the kernel wires itself — every interface backed by a
     * kernel accessor or a dependency-free construction. Applications on
     * config/services.php only declare what they add on top.
     *
     * @return array<class-string, \Closure>
     */
    protected function coreServices(): array
    {
        return [
            ClockInterface::class => fn () => new Clock(),
            CsrfTokenManagerInterface::class => fn () => $this->csrfTokenManager(),
            DebugStack::class => fn () => $this->debugStack,
            EntityManagerInterface::class => fn () => $this->entityManager(),
            Environment::class => fn () => $this->environment(),
            EventDispatcherInterface::class => fn () => $this->eventDispatcher(),
            FlashBagAwareSessionInterface::class => fn () => $this->session(),
            FlashBagInterface::class => fn () => $this->session()->getFlashBag(),
            ParameterResolverInterface::class => fn () => $this->parameterResolver(),
            ProfilerInterface::class => fn () => $this->profiler(),
            ResponseFactoryInterface::class => fn () => new Psr17Factory(),
            ResponseInterface::class => fn () => new Response(),
            RouterInterface::class => fn () => $this->router(),
            SerializerInterface::class => fn () => $this->serializer(),
            ServerRequestInterface::class => fn () => $this->request(),
            SessionIdleStatus::class => fn () => new SessionIdleStatus($this->idleSecondsRemaining()),
            SessionInterface::class => fn () => $this->session(),
            Stopwatch::class => fn () => $this->stopwatch(),
            TokenStorageInterface::class => fn () => $this->tokenStorage(),
            UrlGeneratorInterface::class => fn () => $this->urlGenerator(),
            UserCheckerInterface::class => fn () => new UserChecker(),
            UserPasswordHasherInterface::class => fn () => new UserPasswordHasher(),
            UserProviderInterface::class => fn () => $this->userProvider(),
            ValidatorInterface::class => fn () => $this->validator(),
        ];
    }

    /**
     * @param array<string, true> $resolving
     *
     * @throws NotFoundException
     * @throws DbalException
     */
    protected function resolve(string $id, ?string $interface, array $resolving): mixed
    {
        // The property-based stack survives nested get() calls made from
        // inside factory closures, so a cycle through any number of services
        // is caught and reported as the full chain, not a stack overflow.
        if (isset($this->resolvingStack[$id])) {
            $chain = implode(' -> ', [...array_keys($this->resolvingStack), $id]);
            throw new \RuntimeException("Circular dependency detected: {$chain}");
        }

        $this->resolvingStack[$id] = true;

        try {
            if ($this->isKernelClass($id)) {
                throw new \LogicException(sprintf('Injecting "%s" (the kernel/app) as a dependency is not allowed. Use specific service accessors instead (e.g. router(), serializer(), session()).', $id));
            }

            if (isset($this->services[$id])) {
                $this->triggerServiceDeprecation($id);

                if (isset($this->sharedServices[$id], $this->instances[$id])) {
                    $instance = $this->instances[$id];
                } else {
                    $instance = $this->services[$id]($this);

                    if (isset($this->sharedServices[$id])) {
                        $this->instances[$id] = $instance;
                    }
                }
            } elseif (array_key_exists($id, $this->interfaceMap)) {
                $instance = $this->interfaceMap[$id]();
            } elseif (isset($this->instances[$id])) {
                $instance = $this->instances[$id];
            } elseif (isset($this->authenticators[$id])) {
                $instance = $this->authenticators[$id]($this);
            } elseif (array_key_exists($id, $this->repositories())) {
                // Last of the kernel's own sources: listing repositories
                // builds the entity manager and loads every entity's
                // metadata, so the in-memory tables above answer first and
                // an application without Doctrine still resolves its
                // authenticators.
                $instance = $this->getRepository($id);
            } elseif ($this->fallbackHas($id)) {
                $instance = $this->fallbackContainer->get($id);
            } elseif ($this->autowire && null !== $plan = $this->autowirePlan($id)) {
                $instance = $this->autowireInstance($id, $plan);
            } else {
                throw new NotFoundException($this->notFoundMessage($id));
            }

            if ($interface && !$instance instanceof $interface) {
                throw new \RuntimeException(sprintf('Service "%s" does not implement required interface "%s".', get_debug_type($instance), $interface));
            }

            return $instance;
        } catch (\Error $e) {
            if ($e instanceof \ArgumentCountError) {
                throw new UnresolvableServiceException($id, $e);
            }
            throw $e;
        } finally {
            unset($this->resolvingStack[$id]);
        }
    }

    /**
     * Craft the not-found message: name the requesting service when the miss
     * happened inside another factory, and suggest near-miss ids — including
     * which module registered them, when a module did.
     *
     * Reaches no further than what is already in memory: rendering an error
     * must not open a database connection.
     */
    private function notFoundMessage(string $id): string
    {
        $message = "Class or parameter {$id} is not found.";

        // The id itself is on top of the stack; the entry below it (if any)
        // is the service whose factory asked for it.
        $stack = array_keys($this->resolvingStack);
        if (count($stack) >= 2) {
            $message .= sprintf(' (needed by "%s")', $stack[count($stack) - 2]);
        }

        // Not a typo: the id exists behind the kernel but the compiler
        // dropped it. Say exactly that instead of guessing near-misses.
        if (null !== $hint = $this->fallbackRemovalHint($id)) {
            return $message.' '.$hint;
        }

        // Autowiring is on and the class exists, but one parameter stopped it.
        if (isset($this->autowireRefusals[$id])) {
            return $message.sprintf(' It could not be autowired: %s.', $this->autowireRefusals[$id]);
        }

        // Declared and already-discovered repositories, not repositories():
        // building that map reads the mapping metadata, and a did-you-mean
        // must not open a connection.
        $known = [
            ...array_keys($this->services),
            ...array_keys($this->interfaceMap),
            ...array_keys($this->instances),
            ...array_keys($this->declaredRepositories),
            ...array_keys($this->repositories ?? []),
            ...array_keys($this->authenticators),
        ];

        // A Symfony container behind this one lists its ids too, so a typo in
        // a container.php service is caught by the same message.
        if (null !== $this->fallbackContainer && method_exists($this->fallbackContainer, 'getServiceIds')) {
            /** @var list<string> $fallbackIds */
            $fallbackIds = $this->fallbackContainer->getServiceIds();
            $known = [...$known, ...$fallbackIds];
        }

        $alternatives = [];
        foreach (array_unique($known) as $candidate) {
            $shortId = substr((string) strrchr('\\'.$id, '\\'), 1);
            $shortCandidate = substr((string) strrchr('\\'.$candidate, '\\'), 1);
            if (levenshtein($shortId, $shortCandidate) <= strlen($shortId) / 3 || str_contains($candidate, $id)) {
                $alternatives[] = isset($this->serviceProvenance[$candidate])
                    ? sprintf('"%s" (from module "%s")', $candidate, $this->serviceProvenance[$candidate])
                    : sprintf('"%s"', $candidate);
            }
        }

        if ([] !== $alternatives) {
            $message .= ' Did you mean '.implode(', ', array_slice($alternatives, 0, 3)).'?';
        }

        return $message;
    }

    /**
     * The actionable half of a miss: the id was declared in the Symfony
     * container behind this one, but private, so the compiler removed it
     * (or kept it injectable only). Null when that is not what happened.
     */
    private function fallbackRemovalHint(string $id): ?string
    {
        if (null === $this->fallbackContainer || !method_exists($this->fallbackContainer, 'getRemovedIds')) {
            return null;
        }

        /** @var array<string, true> $removed */
        $removed = $this->fallbackContainer->getRemovedIds();

        if (!isset($removed[$id])) {
            return null;
        }

        return sprintf('"%s" is declared in the Symfony container but private, so it cannot be fetched by id: mark it public, tag it "spline.controller" or name it *Controller if it is one, or build the container with ContainerFactory(public: true).', $id);
    }

    /**
     * Warn once per process when a deprecated service id is resolved.
     */
    private function triggerServiceDeprecation(string $id): void
    {
        if (!isset($this->deprecatedServices[$id]) || isset($this->triggeredDeprecations[$id])) {
            return;
        }

        $this->triggeredDeprecations[$id] = true;
        trigger_error($this->deprecatedServices[$id], \E_USER_DEPRECATED);
    }

    /**
     * Returns true if $id refers to the kernel itself, any of its parent classes,
     * or any interface it implements (e.g. AppInterface, ContainerInterface).
     */
    private function isKernelClass(string $id): bool
    {
        return (class_exists($id) || interface_exists($id)) && is_a(static::class, $id, true);
    }

    /**
     * Every id the kernel answers from a table, described, sorted by id: the
     * declared services, core services, instances, authenticators,
     * repositories and the ids of a Symfony container behind the
     * kernel. Autowirable classes are not listed — any class could be one —
     * but {@see describeService()} describes them by name.
     *
     * Nothing is resolved. Listing the repositories reads the mapping
     * metadata; when that fails, the repositories are left out rather than
     * failing the listing.
     *
     * @return list<ServiceDescription>
     */
    public function describeServices(): array
    {
        $ids = [
            ...array_keys($this->services),
            ...array_keys($this->interfaceMap),
            ...array_keys($this->instances),
            ...array_keys($this->authenticators),
        ];

        try {
            $ids = [...$ids, ...array_keys($this->repositories())];
        } catch (\Throwable) {
            // A debug listing must not die on a broken mapping; describe the rest.
        }

        if (null !== $this->fallbackContainer && method_exists($this->fallbackContainer, 'getServiceIds')) {
            /** @var list<string> $fallbackIds */
            $fallbackIds = $this->fallbackContainer->getServiceIds();
            // Symfony's own plumbing ('.service_locator.…', 'service_container')
            // is not something an application asks for.
            foreach ($fallbackIds as $fallbackId) {
                if (!str_starts_with($fallbackId, '.') && 'service_container' !== $fallbackId) {
                    $ids[] = $fallbackId;
                }
            }
        }

        $ids = array_unique(array_map('strval', $ids));
        sort($ids, \SORT_STRING | \SORT_FLAG_CASE);

        $descriptions = [];
        foreach ($ids as $id) {
            if (null !== $description = $this->describeService($id)) {
                $descriptions[] = $description;
            }
        }

        return $descriptions;
    }

    /**
     * Where $id would come from on get(), without resolving it: the source
     * that answers, the lower sources it shadows, the declarations it
     * replaced, its lifetime, alias target and deprecation, and a #[Service]
     * accessor that returns the same type. Null when nothing answers it — the
     * same answer as has().
     */
    public function describeService(string $id): ?ServiceDescription
    {
        if ($this->isKernelClass($id)) {
            return null;
        }

        // The same sources as resolve(), in the same order.
        $sources = [];
        if (isset($this->services[$id])) {
            $sources[] = isset($this->serviceProvenance[$id]) ? ServiceDescription::SOURCE_MODULE : ServiceDescription::SOURCE_APPLICATION;
        }
        if (array_key_exists($id, $this->interfaceMap)) {
            $sources[] = ServiceDescription::SOURCE_CORE;
        }
        // A shared() service lands in the instance table once resolved; that
        // is its cache, not a second source.
        if (isset($this->instances[$id]) && !isset($this->sharedServices[$id])) {
            $sources[] = ServiceDescription::SOURCE_INSTANCE;
        }
        if (isset($this->authenticators[$id])) {
            $sources[] = ServiceDescription::SOURCE_AUTHENTICATOR;
        }
        try {
            if (array_key_exists($id, $this->repositories())) {
                $sources[] = ServiceDescription::SOURCE_REPOSITORY;
            }
        } catch (\Throwable) {
            // Unreadable mapping: describe the id from the other sources.
        }
        // The bridge registers every kernel id in the Symfony container so
        // its services can autowire them; that entry calls back here and is
        // not a second source. Only a definition container.php made counts.
        if ($this->fallbackHas($id) && ([] === $sources || !isset($this->bridgedIds()[$id]))) {
            $sources[] = ServiceDescription::SOURCE_SYMFONY;
        }
        if ([] === $sources && $this->autowire && null !== $this->autowirePlan($id)) {
            $sources[] = ServiceDescription::SOURCE_AUTOWIRED;
        }

        if ([] === $sources) {
            return null;
        }

        $source = array_shift($sources);
        $declared = \in_array($source, [ServiceDescription::SOURCE_APPLICATION, ServiceDescription::SOURCE_MODULE], true);

        $lifetime = match (true) {
            $declared => isset($this->sharedServices[$id]) ? ServiceDescription::LIFETIME_SHARED : ServiceDescription::LIFETIME_FRESH,
            ServiceDescription::SOURCE_AUTOWIRED === $source => ServiceDescription::LIFETIME_FRESH,
            default => ServiceDescription::LIFETIME_SOURCE,
        };

        return new ServiceDescription(
            id: $id,
            source: $source,
            module: ServiceDescription::SOURCE_MODULE === $source ? $this->serviceProvenance[$id] : null,
            lifetime: $lifetime,
            aliasOf: $declared ? ($this->serviceAliases[$id] ?? null) : null,
            deprecation: $declared ? ($this->deprecatedServices[$id] ?? null) : null,
            shadows: $sources,
            overrides: $declared ? ($this->serviceOverrides[$id] ?? []) : [],
            accessor: $this->accessorReturning($id),
        );
    }

    /**
     * The ids the Symfony container behind the kernel answers only through
     * the bridge, read from the parameter the factory publishes. Empty when
     * there is no such container or it predates the parameter.
     *
     * @return array<string, true>
     */
    private function bridgedIds(): array
    {
        $container = $this->fallbackContainer;
        $name = ContainerFactoryInterface::BRIDGED_IDS_PARAMETER;

        if (null === $container
            || !method_exists($container, 'hasParameter')
            || !method_exists($container, 'getParameter')
            || !$container->hasParameter($name)
        ) {
            return [];
        }

        $ids = $container->getParameter($name);

        return \is_array($ids) ? array_fill_keys(array_map('strval', $ids), true) : [];
    }

    /**
     * The #[Service] accessor whose declared return type is exactly $id, if
     * one is. '@name' and direct calls reach it without get().
     */
    private function accessorReturning(string $id): ?string
    {
        foreach (array_keys($this->serviceMethods()) as $method) {
            $type = (new \ReflectionMethod($this, $method))->getReturnType();

            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin() && $type->getName() === $id) {
                return $method;
            }
        }

        return null;
    }

    /**
     * @throws DbalException
     */
    public function has(string $id): bool
    {
        if ($this->isKernelClass($id)) {
            return false;
        }

        // Same sources as resolve(), in the same order, so has() and get()
        // never disagree about an id.
        return isset($this->services[$id])
            || array_key_exists($id, $this->interfaceMap)
            || isset($this->instances[$id])
            || isset($this->authenticators[$id])
            || array_key_exists($id, $this->repositories())
            || $this->fallbackHas($id)
            || ($this->autowire && null !== $this->autowirePlan($id));
    }

    /**
     * How to build $id from its constructor, or null when it cannot be: not
     * a class, not instantiable, or a parameter nothing can fill. Reflected
     * once per class per process.
     *
     * @return list<array{name: string, service?: string, value?: mixed}>|null
     */
    private function autowirePlan(string $id): ?array
    {
        if (\array_key_exists($id, $this->autowirePlans)) {
            return $this->autowirePlans[$id];
        }

        if (!class_exists($id) || $this->isKernelClass($id)) {
            return $this->autowirePlans[$id] = null;
        }

        $class = new \ReflectionClass($id);

        if (!$class->isInstantiable()) {
            return $this->autowirePlans[$id] = null;
        }

        $plan = [];

        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $parameter->getName();

            // A class type the container answers is a service; otherwise the
            // parameter's own default, or null when it allows one. A required
            // parameter nothing can fill makes the class not autowirable —
            // the miss is reported as not found, with the reason.
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin() && $this->has($type->getName())) {
                $plan[] = ['name' => $name, 'service' => $type->getName()];
            } elseif ($parameter->isDefaultValueAvailable()) {
                $plan[] = ['name' => $name, 'value' => $parameter->getDefaultValue()];
            } elseif (null === $type || $type->allowsNull()) {
                $plan[] = ['name' => $name, 'value' => null];
            } else {
                $this->autowireRefusals[$id] = sprintf('its constructor parameter $%s (%s) is neither a service this container answers nor optional', $name, $type instanceof \ReflectionNamedType ? $type->getName() : (string) $type);

                return $this->autowirePlans[$id] = null;
            }
        }

        return $this->autowirePlans[$id] = $plan;
    }

    /**
     * @param list<array{name: string, service?: string, value?: mixed}> $plan
     */
    private function autowireInstance(string $id, array $plan): object
    {
        $arguments = [];

        foreach ($plan as $parameter) {
            $arguments[$parameter['name']] = isset($parameter['service'])
                ? $this->get($parameter['service'])
                : ($parameter['value'] ?? null);
        }

        return new $id(...$arguments);
    }

    /**
     * Whether the container behind this one can actually hand out $id. A
     * compiled ContainerBuilder still answers has() for a definition the
     * compiler kept private and then throws on get(); a dumped container says
     * no. Ask the same question of both.
     *
     * @phpstan-assert-if-true !null $this->fallbackContainer
     */
    private function fallbackHas(string $id): bool
    {
        return null !== $this->fallbackContainer
            && $this->fallbackContainer->has($id)
            && null === $this->fallbackRemovalHint($id);
    }

    public function setFallbackContainer(?ContainerInterface $container): static
    {
        if ($container === $this) {
            throw new \LogicException('The kernel cannot be its own fallback container.');
        }

        $this->fallbackContainer = $container;

        return $this;
    }

    /**
     * Declare the repository => entity map, normally from config/repositories.php.
     *
     * Declaring even one keeps Doctrine out of service resolution entirely:
     * the map answers, and the mapping metadata is never read to build it.
     * Call before boot(), alongside configureServices().
     *
     * @param array<class-string, class-string> $repositories
     */
    public function configureRepositories(array $repositories): static
    {
        $this->declaredRepositories = $repositories;
        $this->repositories = null;

        return $this;
    }

    /**
     * The repository => entity map: what the application declared, or what the
     * mapping metadata yields when it declared nothing.
     *
     * An empty declaration means "none was declared", so a config file that is
     * missing — or that an application forgot to wire — still discovers rather
     * than silently answering for no repository at all. An application without
     * Doctrine declares its repositories, or has none to resolve.
     *
     * @return array<class-string, class-string>
     *
     * @throws DbalException
     */
    public function repositories(): array
    {
        return $this->repositories ??= [] !== $this->declaredRepositories
            ? $this->declaredRepositories
            : $this->getRepositoriesAndEntities();
    }

    /**
     * @return array<class-string, class-string>
     *
     * @throws DbalException
     */
    protected function getRepositoriesAndEntities(): array
    {
        $repositories = [];
        $metadata = $this->entityManager()->getMetadataFactory()->getAllMetadata();

        foreach ($metadata as $classMetadata) {
            $entityClass = $classMetadata->getName();
            $repositoryClass = $this->entityManager()->getRepository($entityClass)::class;
            $repositories[$repositoryClass] = $entityClass;
        }

        return $repositories;
    }

    /**
     * @throws DbalException
     */
    public function getRepository(string $repositoryClass): object
    {
        $repositories = $this->repositories();

        if (!array_key_exists($repositoryClass, $repositories)) {
            throw new \InvalidArgumentException("Repository {$repositoryClass} not found.");
        }

        $entityClass = $repositories[$repositoryClass];

        return $this->entityManager()->getRepository($entityClass);
    }

    /**
     * Drop the services cached for the current request.
     *
     * Call this from your application's reset() instead of clearing the
     * instance table by hand: which container state goes and which stays is
     * the container's business. The memo and process-state tables stay —
     * clearing one only re-pays the reflection, or re-warns.
     *
     * shared() services are rebuilt on their next resolve; set() services
     * were never cached to begin with.
     */
    protected function resetServiceInstances(): void
    {
        $this->instances = [];
    }

    public function getParameterBag(): ParameterBag
    {
        return $this->parameterBag ??= new ParameterBag();
    }

    /**
     * @return array<mixed>|bool|string|int|float|null
     */
    public function getParameter(string $name): array|bool|string|int|float|null
    {
        return $this->getParameterBag()->get($name);
    }

    public function hasParameter(string $name): bool
    {
        return $this->getParameterBag()->has($name);
    }

    /**
     * @param array<mixed>|bool|string|int|float|null $value
     */
    public function setParameter(string $name, array|bool|string|int|float|null $value): void
    {
        $this->getParameterBag()->set($name, $value);
    }
}
