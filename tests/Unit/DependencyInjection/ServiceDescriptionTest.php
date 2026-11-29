<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\DependencyInjection;

use Psr\Clock\ClockInterface;
use Spline\Framework\Core\AppInterface;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\DependencyInjection\ServiceDescription;
use Spline\Framework\Exception\NotFoundException;
use Spline\Framework\Security\TwoFactor\TotpService;
use Spline\Framework\Tests\App\App;
use Spline\Framework\Tests\App\AppFactory;
use Spline\Framework\Tests\App\Module\Demo\DemoService;
use Spline\Framework\Tests\Case\AppTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * describeService(): where an id comes from, what it replaced and shadows,
 * and how long it lives — the data behind debug:container.
 */
class ServiceDescriptionTest extends AppTestCase
{
    public function testAModuleIdNamesItsModule(): void
    {
        $d = $this->app()->describeService(DemoService::class);

        $this->assertNotNull($d);
        $this->assertSame(ServiceDescription::SOURCE_MODULE, $d->source);
        $this->assertSame('demo', $d->module);
        $this->assertSame('module "demo"', $d->sourceLabel());
        $this->assertSame([], $d->overrides);
    }

    public function testACoreServiceIsCoreAndDoesNotShadowItsOwnSymfonyBridge(): void
    {
        $d = $this->app()->describeService(SessionInterface::class);

        $this->assertNotNull($d);
        $this->assertSame(ServiceDescription::SOURCE_CORE, $d->source);
        $this->assertSame(ServiceDescription::LIFETIME_SOURCE, $d->lifetime);
        // The test app runs with the Symfony container behind the kernel,
        // which re-registers every kernel id; that copy is not a shadow.
        $this->assertSame([], $d->shadows);
    }

    public function testAnApplicationRedeclaringAModuleIdOwnsItAndRecordsTheOverride(): void
    {
        $app = $this->freshApp();
        $services = new ServiceConfigurator();
        $services->set(DemoService::class, fn () => new DemoService([]));
        $app->configureServices($services);

        $d = $app->describeService(DemoService::class);

        $this->assertNotNull($d);
        $this->assertSame(ServiceDescription::SOURCE_APPLICATION, $d->source);
        $this->assertNull($d->module);
        $this->assertSame(['module "demo"'], $d->overrides);
    }

    public function testDidYouMeanNoLongerCreditsAModuleWithAnIdTheApplicationTookOver(): void
    {
        $app = $this->freshApp();
        $services = new ServiceConfigurator();
        $services->set(DemoService::class, fn () => new DemoService([]));
        $app->configureServices($services);

        try {
            $app->get(DemoService::class.'x');
            $this->fail('Expected a NotFoundException.');
        } catch (NotFoundException $e) {
            $this->assertStringContainsString('"'.DemoService::class.'"', $e->getMessage());
            $this->assertStringNotContainsString('from module', $e->getMessage());
        }
    }

    public function testAnApplicationOverridingACoreServiceShadowsIt(): void
    {
        $app = $this->freshApp();
        $services = new ServiceConfigurator();
        $services->shared(ClockInterface::class, fn () => new Clock());
        $app->configureServices($services);

        $d = $app->describeService(ClockInterface::class);

        $this->assertNotNull($d);
        $this->assertSame(ServiceDescription::SOURCE_APPLICATION, $d->source);
        $this->assertSame([ServiceDescription::SOURCE_CORE], $d->shadows);
        $this->assertSame(ServiceDescription::LIFETIME_SHARED, $d->lifetime);
    }

    public function testLifetimeAliasAndDeprecationAreReported(): void
    {
        $app = $this->freshApp();
        $services = new ServiceConfigurator();
        $services
            ->set(\ArrayObject::class, fn () => new \ArrayObject())
            ->shared(\SplStack::class, fn () => new \SplStack())
            ->alias(\Countable::class, \ArrayObject::class)
            ->deprecate(\Countable::class, 'Use ArrayObject.');
        $app->configureServices($services);

        $fresh = $app->describeService(\ArrayObject::class);
        $shared = $app->describeService(\SplStack::class);
        $alias = $app->describeService(\Countable::class);

        $this->assertNotNull($fresh);
        $this->assertNotNull($shared);
        $this->assertNotNull($alias);
        $this->assertSame(ServiceDescription::LIFETIME_FRESH, $fresh->lifetime);
        $this->assertNull($fresh->aliasOf);
        $this->assertSame(ServiceDescription::LIFETIME_SHARED, $shared->lifetime);
        $this->assertSame(\ArrayObject::class, $alias->aliasOf);
        $this->assertSame('Use ArrayObject.', $alias->deprecation);
    }

    public function testRedeclaringAnAliasWithSetDropsTheAlias(): void
    {
        $app = $this->freshApp();
        $first = new ServiceConfigurator();
        $first->set(\ArrayObject::class, fn () => new \ArrayObject())->alias(\Countable::class, \ArrayObject::class);
        $app->configureServices($first);

        $second = new ServiceConfigurator();
        $second->set(\Countable::class, fn () => new \ArrayObject());
        $app->configureServices($second);

        $d = $app->describeService(\Countable::class);

        $this->assertNotNull($d);
        $this->assertNull($d->aliasOf);
        $this->assertSame([ServiceDescription::SOURCE_APPLICATION], $d->overrides);
    }

    public function testAServiceAccessorOfTheSameTypeIsNamed(): void
    {
        $d = $this->app()->describeService(TotpService::class);

        $this->assertNotNull($d);
        $this->assertSame('totpService', $d->accessor);
    }

    public function testAnAutowirableClassIsDescribedByNameOnlyWhenAutowiringIsOn(): void
    {
        $this->assertNull($this->freshApp()->describeService(\SplObjectStorage::class));

        $app = $this->freshApp()->configureAutowiring();
        $d = $app->describeService(\SplObjectStorage::class);

        $this->assertNotNull($d);
        $this->assertSame(ServiceDescription::SOURCE_AUTOWIRED, $d->source);
        $this->assertSame(ServiceDescription::LIFETIME_FRESH, $d->lifetime);
        $this->assertNotContains(\SplObjectStorage::class, array_map(fn (ServiceDescription $s) => $s->id, $app->describeServices()));
    }

    public function testUnknownIdsAndTheKernelItselfAreNotDescribed(): void
    {
        $this->assertNull($this->app()->describeService('Nope\\Missing'));
        $this->assertNull($this->app()->describeService(AppInterface::class));
        $this->assertNull($this->app()->describeService(App::class));
    }

    public function testTheListingAgreesWithHas(): void
    {
        $descriptions = $this->app()->describeServices();

        $this->assertNotEmpty($descriptions);
        $ids = array_map(fn (ServiceDescription $d) => $d->id, $descriptions);
        $this->assertContains(DemoService::class, $ids);
        $this->assertContains(SessionInterface::class, $ids);
        foreach ($ids as $id) {
            $this->assertTrue($this->app()->has($id), $id.' is listed, so has() must answer it');
        }
    }

    /**
     * An app of its own, for tests that redeclare ids the shared one serves
     * to every other test.
     */
    private function freshApp(): App
    {
        $app = AppFactory::create(dirname(__DIR__, 3));
        $app->initializeConsoleState();

        return $app;
    }
}
