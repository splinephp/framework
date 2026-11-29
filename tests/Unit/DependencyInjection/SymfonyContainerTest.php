<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\DependencyInjection;

use Spline\Framework\DependencyInjection\ContainerFactoryInterface;
use Spline\Framework\DependencyInjection\Symfony\ContainerFactory;
use Spline\Framework\DependencyInjection\Symfony\UserProviderPass;
use Spline\Framework\Exception\NotFoundException;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Framework\Tests\App\AppFactory;
use Spline\Framework\Tests\App\Module\Demo\DemoCounter;
use Spline\Framework\Tests\App\Module\Demo\DemoSymfonyService;
use Spline\Framework\Tests\App\Module\Demo\DependencyInjection\GreetingRegistry;
use Spline\Framework\Tests\App\Symfony\Greeter;
use Spline\Framework\Tests\App\Symfony\GreeterController;
use Spline\Framework\Tests\App\Symfony\GreeterEndpoint;
use Spline\Framework\Tests\App\Symfony\TaggedUserProvider;
use Spline\Framework\Tests\Case\AppTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The Symfony container behind the kernel, as the test app opts in through
 * AppFactory: config/container.php for the application, config/container.php
 * per module, and the bridge that shows the kernel's services to both.
 */
class SymfonyContainerTest extends AppTestCase
{
    public function testASymfonyServiceResolvesThroughTheKernel(): void
    {
        $greeter = $this->app()->get(Greeter::class);

        $this->assertInstanceOf(Greeter::class, $greeter);
        $this->assertSame('Hello, Ada (25 per page)', $greeter->greet('Ada'));
    }

    public function testTheBridgeHandsOutTheKernelsOwnServices(): void
    {
        $greeter = $this->app()->get(Greeter::class);
        $this->assertInstanceOf(Greeter::class, $greeter);

        // A core service, by the interface the kernel declares it under.
        $this->assertSame($this->app()->entityManager(), $greeter->entityManager);
        // A module service the kernel declares — with the manifest config merged.
        $this->assertInstanceOf(DemoCounter::class, $greeter->counter);
        $this->assertSame(25, $greeter->counter->perPage);
    }

    public function testTheKernelKeepsFirstSayOnItsOwnIds(): void
    {
        // DemoCounter is a kernel set() service: fresh on every get(), even
        // though the Symfony graph also knows the id through the bridge.
        $this->assertNotSame($this->app()->get(DemoCounter::class), $this->app()->get(DemoCounter::class));
        $this->assertTrue($this->app()->has(Greeter::class), 'has() sees the fallback container.');
    }

    public function testAControllerTheSymfonyContainerKnowsIsBuiltThere(): void
    {
        $controller = $this->app()->getController(GreeterController::class);

        $this->assertInstanceOf(GreeterController::class, $controller);
        $this->assertInstanceOf(Greeter::class, $controller->greeter, 'Autowired by Symfony, public by the Controller suffix.');
        $this->assertSame($this->app()->get(Greeter::class), $controller->greeter, 'Autowired from the container.');
        $this->assertSame($controller, $this->app()->getController(GreeterController::class), 'Cached per request like any controller.');
    }

    public function testAModuleContributesToTheSymfonyContainerLikeABundle(): void
    {
        $service = $this->app()->get(DemoSymfonyService::class);

        $this->assertInstanceOf(DemoSymfonyService::class, $service);
        // From '%module.demo.per_page%' / '%module.demo.flavor%': manifest over defaults.
        $this->assertSame(25, $service->perPage);
        $this->assertSame('plain', $service->flavor);
    }

    public function testAModulesCompilerPassCollectsTaggedServicesAcrossBoundaries(): void
    {
        // The demo module owns the tag, the pass and the registry; the
        // application's container.php tags Greeter, the module's own
        // container.php tags DemoSymfonyService. Neither side names the other.
        $registry = $this->app()->get(GreetingRegistry::class);

        $this->assertInstanceOf(GreetingRegistry::class, $registry);
        $this->assertSame([DemoSymfonyService::class, Greeter::class], $registry->classes());
        $this->assertSame($this->app()->get(Greeter::class), $registry->greetings[1], 'Same shared instance the kernel hands out within the request.');
    }

    public function testResetDropsSymfonyServiceInstancesBetweenRequests(): void
    {
        $before = $this->app()->get(Greeter::class);
        $this->assertSame($before, $this->app()->get(Greeter::class), 'Shared within a request.');

        $this->app()->resetModules();

        $this->assertNotSame($before, $this->app()->get(Greeter::class), 'Rebuilt after reset().');
    }

    public function testAnUnknownIdSuggestsSymfonyIdsToo(): void
    {
        try {
            $this->app()->get('Spline\Framework\Tests\App\Symfony\Greter');
            $this->fail('Expected a NotFoundException.');
        } catch (NotFoundException $e) {
            $this->assertStringContainsString(Greeter::class, $e->getMessage());
        }
    }

    public function testTheBuilderCarriesKernelParametersAndTheModuleConfig(): void
    {
        $builder = (new ContainerFactory(AppFactory::containerFile($this->app()->baseDir)))->build($this->app());

        $this->assertInstanceOf(ContainerBuilder::class, $builder);
        $this->assertSame($this->app()->baseDir, $builder->getParameter('kernel.base_dir'));
        $this->assertSame('test', $builder->getParameter('kernel.environment'));
        $this->assertTrue($builder->getParameter('kernel.debug'));
        $this->assertSame(['per_page' => 25, 'flavor' => 'plain'], $builder->getParameter('module.demo'));
        $this->assertSame(25, $builder->getParameter('module.demo.per_page'));
        $this->assertSame('plain', $builder->getParameter('module.demo.built_with'), 'The optional build() hook ran with the merged config.');
        $this->assertTrue($builder->hasDefinition(ContainerFactory::KERNEL_ID));
        $this->assertTrue($builder->hasDefinition(\Doctrine\ORM\EntityManagerInterface::class), 'Core services are bridged.');
        $this->assertFalse($builder->getDefinition(\Doctrine\ORM\EntityManagerInterface::class)->isShared(), 'Bridged services defer sharing to the kernel.');
    }

    public function testTheKernelIsNeverBridgedUnderItsOwnType(): void
    {
        $builder = (new ContainerFactory(AppFactory::containerFile($this->app()->baseDir)))->build($this->app());

        $this->assertFalse($builder->has($this->app()::class));
        $this->assertFalse($builder->has(\Spline\Framework\Core\AppInterface::class));
    }

    public function testADumpedContainerIsWrittenOnceAndLoadedFromTheCache(): void
    {
        $varDir = sys_get_temp_dir().'/spline-symfony-'.bin2hex(random_bytes(4));
        $factory = new ContainerFactory(AppFactory::containerFile($this->app()->baseDir), dump: true);

        try {
            $app = AppFactory::create($this->app()->baseDir, null, $factory, $varDir);

            $files = glob($app->cacheDir().'/container/SplineContainer_*.php') ?: [];
            $this->assertCount(1, $files, 'One compiled class per cache location.');

            $greeter = $app->get(Greeter::class);
            $this->assertInstanceOf(Greeter::class, $greeter);
            $this->assertSame('Hello, Ada (25 per page)', $greeter->greet('Ada'));

            // The compile-time result survived the dump: the pass ran once,
            // and the dumped class carries the collected references.
            $registry = $app->get(GreetingRegistry::class);
            $this->assertInstanceOf(GreetingRegistry::class, $registry);
            $this->assertSame([DemoSymfonyService::class, Greeter::class], $registry->classes());
            $this->assertStringContainsString('GreetingRegistry', (string) file_get_contents($files[0]));

            // A second create() in the same process reuses the class and the file.
            $again = $factory->create($app);
            $this->assertInstanceOf(Container::class, $again);
            $this->assertInstanceOf(Greeter::class, $again->get(Greeter::class));
            $this->assertCount(1, glob($app->cacheDir().'/container/SplineContainer_*.php') ?: []);
        } finally {
            if (is_dir($varDir)) {
                exec('rm -rf '.escapeshellarg($varDir));
            }
        }
    }

    public function testAParameterSetAfterBootDoesNotInvalidateTheDumpedContainer(): void
    {
        $varDir = sys_get_temp_dir().'/spline-params-'.bin2hex(random_bytes(4));
        $factory = new ContainerFactory(AppFactory::containerFile($this->app()->baseDir), dump: true);

        try {
            // First boot writes the class and its sidecar.
            AppFactory::create($this->app()->baseDir, null, $factory, $varDir);

            [$file] = glob($varDir.'/cache/*/container/SplineContainer_*.php') ?: [null];
            $this->assertNotNull($file);

            $sidecar = (string) file_get_contents($file.'.manifest');
            $sentinel = '// not rewritten';
            file_put_contents($file, "\n".$sentinel."\n", \FILE_APPEND);

            // A second boot. AppFactory sets configPath after boot() again, so
            // the live bag differs from the one that was dumped — but the hash
            // is taken during create(), before that happens, so both boots
            // describe the same state and nothing is rebuilt. Were it
            // otherwise, every boot in prod would rebuild the container.
            AppFactory::create($this->app()->baseDir, null, $factory, $varDir);

            $this->assertStringContainsString(
                $sentinel,
                (string) file_get_contents($file),
                'A parameter set after boot() must not put the container in a rebuild loop.'
            );
            $this->assertSame($sidecar, (string) file_get_contents($file.'.manifest'), 'Both boots describe the same state.');
        } finally {
            if (is_dir($varDir)) {
                exec('rm -rf '.escapeshellarg($varDir));
            }
        }
    }

    public function testTheManifestHashCoversTheKernelParameterBag(): void
    {
        $factory = new ContainerFactory(AppFactory::containerFile($this->app()->baseDir));
        $app = AppFactory::create($this->app()->baseDir);

        $before = $factory->manifestHash($app);

        $app->setParameter('audit_channel', 'security');
        $this->assertNotSame($before, $factory->manifestHash($app), 'A new parameter moves the hash.');

        $withParameter = $factory->manifestHash($app);
        $app->setParameter('audit_channel', 'billing');
        $this->assertNotSame($withParameter, $factory->manifestHash($app), 'A changed value moves it too.');

        // Nothing else moved it: back to the same value, back to the same hash.
        $app->setParameter('audit_channel', 'security');
        $this->assertSame($withParameter, $factory->manifestHash($app), 'The hash is stable for the same bag.');
    }

    public function testADumpedContainerIsRebuiltWhenAKernelParameterChanges(): void
    {
        $varDir = sys_get_temp_dir().'/spline-params-'.bin2hex(random_bytes(4));
        $factory = new ContainerFactory(AppFactory::containerFile($this->app()->baseDir), dump: true);

        try {
            $app = AppFactory::create($this->app()->baseDir, null, $factory, $varDir);

            // AppFactory sets its own parameters after boot(), so the class on
            // disk was dumped without this one; dump once more so the sidecar
            // describes a bag that contains it.
            $app->setParameter('audit_channel', 'security');
            $factory->create($app);

            [$file] = glob($app->cacheDir().'/container/SplineContainer_*.php') ?: [null];
            $this->assertNotNull($file);
            $manifest = $file.'.manifest';
            $this->assertSame($factory->manifestHash($app), trim((string) file_get_contents($manifest)));

            $sentinel = '// not rewritten';
            file_put_contents($file, "\n".$sentinel."\n", \FILE_APPEND);

            // Same bag: the class is left alone.
            $factory->create($app);
            $this->assertStringContainsString($sentinel, (string) file_get_contents($file), 'An unchanged bag is not a reason to rebuild.');

            // Changed value: rebuilt, even though ConfigCache still calls the
            // file fresh — no resource tracks a kernel parameter.
            $app->setParameter('audit_channel', 'billing');
            $factory->create($app);
            $this->assertStringNotContainsString($sentinel, (string) file_get_contents($file), 'A changed parameter rebuilds the class.');
            $this->assertSame($factory->manifestHash($app), trim((string) file_get_contents($manifest)));
        } finally {
            if (is_dir($varDir)) {
                exec('rm -rf '.escapeshellarg($varDir));
            }
        }
    }

    public function testADumpedContainerIsRebuiltWhenTheModuleSetChanges(): void
    {
        $varDir = sys_get_temp_dir().'/spline-symfony-'.bin2hex(random_bytes(4));
        $factory = new ContainerFactory(AppFactory::containerFile($this->app()->baseDir), dump: true);

        try {
            $app = AppFactory::create($this->app()->baseDir, null, $factory, $varDir);

            [$file] = glob($app->cacheDir().'/container/SplineContainer_*.php') ?: [null];
            $this->assertNotNull($file);
            $manifest = $file.'.manifest';
            $this->assertFileExists($manifest, 'The module-set hash sits beside the compiled class.');

            // The sidecar describes the bag as it stood when the container was
            // built, during boot(); AppFactory sets its own parameters after
            // that, so recomputing here reads a bag the build never saw. One
            // more dump settles the two on the same state.
            $factory->create($app);
            $this->assertSame($factory->manifestHash($app), trim((string) file_get_contents($manifest)));

            // Same module set: the class is left alone (the class is already
            // loaded, so a marker in the file is invisible to the runtime).
            $sentinel = '// not rewritten';
            file_put_contents($file, "\n".$sentinel."\n", \FILE_APPEND);
            $factory->create($app);
            $this->assertStringContainsString($sentinel, (string) file_get_contents($file), 'A fresh cache is not rewritten.');

            // A class dumped from another module set (the sidecar disagrees)
            // is rebuilt even though ConfigCache still calls it fresh.
            file_put_contents($manifest, 'another-module-set');
            $factory->create($app);
            $this->assertStringNotContainsString($sentinel, (string) file_get_contents($file), 'A changed module set rebuilds the class.');
            $this->assertSame($factory->manifestHash($app), trim((string) file_get_contents($manifest)));
        } finally {
            if (is_dir($varDir)) {
                exec('rm -rf '.escapeshellarg($varDir));
            }
        }
    }

    public function testTheControllerTagKeepsAControllerReachableWhenEverythingElseIsPrivate(): void
    {
        $app = AppFactory::create($this->app()->baseDir, null, new ContainerFactory(AppFactory::containerFile($this->app()->baseDir), public: false));
        $app->initializeConsoleState();

        $endpoint = $app->getController(GreeterEndpoint::class);
        $this->assertInstanceOf(GreeterEndpoint::class, $endpoint, 'Public through the spline.controller tag, not the suffix.');
        $this->assertSame('Hello, Ada (25 per page)', $endpoint->greeter->greet('Ada'), 'Autowired like any Symfony service.');
        $this->assertInstanceOf(GreeterController::class, $app->getController(GreeterController::class), 'The suffix still counts.');

        // Greeter is only ever injected, so the compiler kept it private:
        // fetching it by id says exactly that instead of guessing a typo.
        try {
            $app->get(Greeter::class);
            $this->fail('Expected a NotFoundException.');
        } catch (NotFoundException $e) {
            $this->assertStringContainsString('private', $e->getMessage());
            $this->assertStringContainsString('spline.controller', $e->getMessage());
            $this->assertStringNotContainsString('Did you mean', $e->getMessage());
        }

        // And asking for it as a controller fails loudly rather than letting
        // reflection rebuild it behind the definition's back.
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('private');
        $app->getController(Greeter::class);
    }

    public function testATaggedServiceBecomesTheUserProviderInTheSymfonyGraph(): void
    {
        $builder = (new ContainerFactory(AppFactory::containerFile($this->app()->baseDir)))->build($this->app());
        $builder->register(TaggedUserProvider::class, TaggedUserProvider::class)->addTag(UserProviderPass::TAG);
        $builder->compile();

        // Symfony side: the alias replaced the bridged definition.
        $this->assertSame(TaggedUserProvider::class, (string) $builder->getAlias(UserProviderInterface::class));
        $this->assertInstanceOf(TaggedUserProvider::class, $builder->get(ContainerFactoryInterface::USER_PROVIDER_ID));

        // Kernel side: the published id is what an application's userProvider() fetches.
        $provider = $builder->get(ContainerFactoryInterface::USER_PROVIDER_ID);
        $this->assertInstanceOf(UserProviderInterface::class, $provider);
        $this->assertSame('ada', $provider->loadUserByIdentifier('ada')->getUserIdentifier());
    }

    public function testTwoTaggedUserProvidersFailAtCompileTime(): void
    {
        $builder = (new ContainerFactory(AppFactory::containerFile($this->app()->baseDir)))->build($this->app());
        $builder->register('first', TaggedUserProvider::class)->addTag(UserProviderPass::TAG);
        $builder->register('second', TaggedUserProvider::class)->addTag(UserProviderPass::TAG);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('first, second');
        $builder->compile();
    }
}
