<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Spline\Framework\DependencyInjection\ContainerFactoryInterface;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\Module\ModuleRegistry;

/**
 * Module lifecycle: loading the manifest, applying module services and
 * controller maps, and fanning out reset between requests.
 *
 * Behavior only: every property this trait touches is declared on {@see Kernel},
 * which composes it.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
trait AppModules
{
    /**
     * Load the modules listed in config/modules.php and apply their service
     * definitions.
     *
     * Call before configureServices(): a later configureServices() call wins
     * for the same id, so module definitions sit between the kernel's core
     * services and the application's own config/services.php — exactly the
     * override order a consumer expects. Module boot() hooks run at the end of
     * boot(); pair them by calling resetModules() from your reset().
     */
    public function configureModules(?string $file = null): static
    {
        $this->modules = ModuleRegistry::load($this->baseDir, $file ?? $this->baseDir.'/config/modules.php', $this->environment());

        $configurator = new ServiceConfigurator();
        /** @var array<string, string> $provenance */
        $provenance = [];
        /** @var array<string, list<string>> $replaced */
        $replaced = [];
        foreach ($this->modules as $module) {
            $before = $configurator->definitions;
            $module->services($configurator, ModuleRegistry::configFor($this->baseDir, $module));
            // Remember which module declared each id, so a typo's lookup can
            // say where the near-miss came from — and, when a later module
            // redeclares an earlier one's id, that it replaced it. A
            // redeclaration is a new closure, so identity tells them apart.
            foreach ($configurator->definitions as $id => $factory) {
                if (isset($before[$id]) && $before[$id] === $factory) {
                    continue;
                }
                if (isset($before[$id], $provenance[$id])) {
                    $replaced[$id][] = sprintf('module "%s"', $provenance[$id]);
                }
                $provenance[$id] = $module->name();
            }
            // Module controller wiring sits under the application's map: +=
            // keeps existing (app) entries for the same controller id.
            $this->controllers += $module->controllers();
        }

        return $this->applyServices($configurator, $provenance, $replaced);
    }

    /**
     * Fan reset() out to the registered modules. Call from your application's
     * reset() so modules drop per-request state under worker runtimes.
     */
    public function resetModules(bool $terminate = false): void
    {
        // One-shot callbacks first: they return per-request leases (pooled
        // connections, buffers) registered by the factories that took them.
        // Run-and-clear — a shared() factory re-registers on its next build.
        $callbacks = $this->resetCallbacks;
        $this->resetCallbacks = [];

        $failure = null;
        foreach ($callbacks as $callback) {
            try {
                $callback($terminate);
            } catch (\Throwable $e) {
                // Keep resetting; a single bad callback must not leak the rest.
                $failure ??= $e;
            }
        }

        // Framework-owned per-request state: the request timeline and whatever
        // the profiler buffered. The DebugStack stays the application's to
        // reset, as it always was.
        $this->stopwatch?->reset();
        try {
            $this->profiler?->reset();
        } catch (\Throwable $e) {
            $failure ??= $e;
        }

        foreach ($this->modules as $module) {
            try {
                $module->reset();
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        // A resettable container behind this one (Symfony's, typically) drops
        // its service instances the same way a shared() service is dropped:
        // one request, then rebuilt. Symfony's reset() drops synthetic
        // instances too, so the kernel is handed back under the id the
        // bridge published it as. Duck-typed: the kernel names no Symfony
        // class, so it runs without symfony/dependency-injection installed.
        if (null !== $this->fallbackContainer && method_exists($this->fallbackContainer, 'reset')) {
            try {
                $this->fallbackContainer->reset();

                if (method_exists($this->fallbackContainer, 'set')) {
                    $this->fallbackContainer->set(ContainerFactoryInterface::KERNEL_ID, $this);
                }
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        if (null !== $failure) {
            throw $failure instanceof \Exception ? $failure : new \RuntimeException($failure->getMessage(), 0, $failure);
        }
    }

    /**
     * Register a one-shot cleanup to run on the next resetModules() call.
     *
     * Intended for shared() factories that take per-request leases (a pooled
     * connection, an output buffer): register the release next to the take, so
     * create and clean up live in one closure. The callback receives true when
     * the worker is terminating rather than finishing a request. Callbacks are
     * cleared after running — a factory that runs again registers again. Do
     * not call from set() factories: they run on every resolve and would pile
     * up callbacks within a single request.
     *
     * @param callable(bool): void $callback
     */
    public function onReset(callable $callback): void
    {
        $this->resetCallbacks[] = $callback;
    }
}
