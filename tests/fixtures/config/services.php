<?php

declare(strict_types=1);

use Psr\EventDispatcher\EventDispatcherInterface;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\Inertia\CallableRootView;
use Spline\Framework\Inertia\Inertia;
use Spline\Framework\Inertia\Page;
use Spline\Framework\Inertia\RootViewInterface;
use Spline\Framework\Inertia\SharedPropsInterface;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\TwoFactor\TotpService;
use Spline\Framework\Tests\App\App;
use Spline\Framework\Tests\App\RecordingEventDispatcher;

// The kernel wires its own core services (router, session, entity manager,
// CSRF, serializer, …); this file only declares what the test app adds.
return function (ServiceConfigurator $services): void {
    $services
        // The notification seam. One instance for the process, as the kernel
        // keeps it; tests read what was dispatched and clear it between runs.
        ->set(EventDispatcherInterface::class, fn () => RecordingEventDispatcher::instance())
        ->set(TotpService::class, fn (App $app) => $app->totpService())
        ->set(BruteForceProtectionInterface::class, fn (App $app) => $app->bruteForceProtection())
        // Inertia: the document a first visit receives, and the props every page carries.
        ->set(RootViewInterface::class, fn () => new CallableRootView(
            static fn (Page $page): string => '<html><body>'.Inertia::snippet($page).'</body></html>',
        ))
        ->set(SharedPropsInterface::class, fn () => new class implements SharedPropsInterface {
            public function create(): array
            {
                return ['auth' => ['user' => null]];
            }
        });
};
