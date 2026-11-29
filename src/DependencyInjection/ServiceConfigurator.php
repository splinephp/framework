<?php

declare(strict_types=1);

namespace Spline\Framework\DependencyInjection;

/**
 * Service Configurator.
 *
 * Fluent API for declaring application services in one place:
 * `config/services.php`.
 *
 * Every factory closure receives the application as its only argument, so
 * definitions are portable and explicit — no reliance on `$this` binding at
 * `require` time. Closures that need nothing may omit the parameter.
 *
 * The kernel pre-wires its own core services (router, session, entity manager,
 * CSRF, serializer, …), so this file only declares what the application adds —
 * and any entry here overrides the kernel default for the same id.
 *
 * Usage:
 * ```php
 * return function (ServiceConfigurator $services): void {
 *     $services
 *         ->set(Mailer::class, fn (App $app) => new Mailer(
 *             $app->entityManager(),
 *             env('MAIL_DSN'),
 *         ))
 *         // Resolved once per request, then reused (cleared by reset()):
 *         ->shared(MenuRegistry::class, fn (App $app) => new MenuRegistry(
 *             $app->baseDir . '/config/menus.php',
 *         ))
 *         // The panel asks for SharedPropsInterface; this app answers with DefaultProps:
 *         ->alias(SharedPropsInterface::class, DefaultProps::class);
 * };
 * ```
 *
 * `set()` runs the factory on every `get()`. `shared()` caches the first
 * resolution in the kernel's per-request instance table, so it lives exactly as
 * long as one request; use it for services that are expensive to build or must
 * be the same object everywhere within a request. Never mark a service shared
 * when callers expect a fresh object each time (a Response, for example).
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class ServiceConfigurator
{
    /** @var array<string, \Closure> */
    public array $definitions = [];

    /** @var array<string, true> */
    public array $shared = [];

    /** @var array<string, string> Deprecated id => message */
    public array $deprecated = [];

    /** @var array<string, string> Alias id => the id it resolves through, for debug:container */
    public array $aliases = [];

    /**
     * Register a service factory. The closure receives the application and is
     * invoked on every `get($id)`.
     *
     * The id is usually a class or interface name (`Foo::class`), but plain
     * non-namespaced string ids are accepted for backward compatibility —
     * assertResolvableId() enforces the rules at definition time, so the
     * declared type stays `string`, not `class-string`.
     */
    public function set(string $id, \Closure $factory): self
    {
        self::assertResolvableId($id);

        $this->definitions[$id] = $factory;
        unset($this->shared[$id], $this->aliases[$id]);

        return $this;
    }

    /**
     * Register a singleton: the factory runs once and the result is cached in
     * the kernel's instance table.
     *
     * How long it lives is the application's call, not the framework's — the
     * kernel's `reset()` is abstract, and the instance table is in the column
     * an application clears itself (see docs/deployment.md, "The reset
     * contract"). Every reference implementation clears it, which makes this
     * request-scoped in practice; an application that deliberately keeps a
     * service for the life of a worker leaves it in the table, the way the
     * entity manager is kept behind `EntityManagerFactory` on profiling
     * evidence.
     */
    public function shared(string $id, \Closure $factory): self
    {
        self::assertResolvableId($id);

        $this->definitions[$id] = $factory;
        $this->shared[$id] = true;
        unset($this->aliases[$id]);

        return $this;
    }

    /**
     * Point one id at another: `get($alias)` resolves `$target` through the
     * container. Use it to answer a package's interface with an application
     * service without repeating its wiring. The same id rules as set() apply.
     */
    public function alias(string $alias, string $target): self
    {
        if ($alias === $target) {
            throw new \LogicException(sprintf('Service "%s" cannot be an alias of itself.', $alias));
        }

        self::assertResolvableId($target);

        $this->set($alias, fn (\Psr\Container\ContainerInterface $app) => $app->get($target));
        $this->aliases[$alias] = $target;

        return $this;
    }

    /**
     * Load a definition set: a plain array of id => factory, or an object
     * that returns one. A closure value is registered with set() — or
     * shared() when `$shared` is true — and a string value is an alias of
     * the id it names. Anything else is a wiring bug and fails here.
     *
     * The array shape is the one a PSR-11 container consumes directly, so a
     * package's {@see DefinitionsInterface} loads into the kernel through
     * this method and into PHP-DI as it is. The closure receives the
     * container; a factory written against `ContainerInterface` gets the
     * application, which is one.
     *
     * @param array<array-key, \Closure|string>|DefinitionsInterface $definitions
     */
    public function load(array|DefinitionsInterface $definitions, bool $shared = false): self
    {
        $source = $definitions instanceof DefinitionsInterface ? $definitions::class : 'definitions array';

        if ($definitions instanceof DefinitionsInterface) {
            $definitions = $definitions->getDefinitions();
        }

        foreach ($definitions as $id => $definition) {
            if (!\is_string($id)) {
                throw new \LogicException(sprintf('%s: every definition must be keyed by a service id, found key %s.', $source, json_encode($id)));
            }

            if ($definition instanceof \Closure) {
                $shared ? $this->shared($id, $definition) : $this->set($id, $definition);
            } elseif (\is_string($definition)) {
                $this->alias($id, $definition);
            } else {
                throw new \LogicException(sprintf('%s: the definition of "%s" must be a factory closure or the id it aliases, %s given.', $source, $id, get_debug_type($definition)));
            }
        }

        return $this;
    }

    /**
     * Mark a service id as deprecated: resolving it still works but triggers
     * an E_USER_DEPRECATED warning once per process, pointing consumers at
     * the replacement. Works on aliases too — the classic use is renaming a
     * service while keeping the old id alive for one release:
     *
     * ```php
     * $services
     *     ->set(MediaRepository::class, fn (App $app) => ...)
     *     ->alias(MediaStore::class, MediaRepository::class)
     *     ->deprecate(MediaStore::class, 'The "MediaStore" id is deprecated, use "MediaRepository".');
     * ```
     *
     * The id must already be declared in this configurator.
     */
    public function deprecate(string $id, string $message): self
    {
        if (!isset($this->definitions[$id])) {
            throw new \LogicException(sprintf('Cannot deprecate "%s": no such service is declared in this configurator.', $id));
        }

        $this->deprecated[$id] = $message;

        return $this;
    }

    /**
     * A namespaced id must name a real class or interface — anything else is a
     * wiring bug that would otherwise surface only as a request-time
     * NotFoundException far from the misspelling.
     *
     * The classic culprit is a `use` import swallowing the namespace: with
     * `use App\App;` in scope, a bare `App\SmartAlbum\Foo::class` compiles to
     * `App\App\SmartAlbum\Foo`. When dropping leading segments produces a class
     * that does exist, the message names it and the fix.
     *
     * Non-namespaced string ids are left alone for backward compatibility.
     */
    private static function assertResolvableId(string $id): void
    {
        if (!str_contains($id, '\\') || class_exists($id) || interface_exists($id)) {
            return;
        }

        $hint = '';
        $parts = explode('\\', $id);
        for ($drop = 1; $drop < count($parts) - 1; ++$drop) {
            $candidate = implode('\\', array_slice($parts, $drop));
            if (class_exists($candidate) || interface_exists($candidate)) {
                $hint = sprintf(
                    ' "%s" does exist — a `use` import in the config file has probably swallowed the'
                    .' namespace (e.g. `use %s;`). Write the id with a leading backslash: \\%s::class.',
                    $candidate,
                    implode('\\', array_slice($parts, 0, $drop + 1)),
                    $candidate
                );
                break;
            }
        }

        throw new \InvalidArgumentException(sprintf('Service id "%s" is not an existing class or interface.%s', $id, $hint));
    }
}
