<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Inertia;

use PHPUnit\Framework\TestCase;
use Spline\Framework\Core\AppInterface;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\Inertia\CallableRootView;
use Spline\Framework\Inertia\Flash\ArrayFlashStore;
use Spline\Framework\Inertia\Flash\FlashStoreInterface;
use Spline\Framework\Inertia\Header;
use Spline\Framework\Inertia\Inertia;
use Spline\Framework\Inertia\InertiaModule;
use Spline\Framework\Inertia\InertiaRenderer;
use Spline\Framework\Inertia\InertiaRendererInterface;
use Spline\Framework\Inertia\Page;
use Spline\Framework\Inertia\RootViewInterface;
use Spline\Framework\Inertia\SharedPropsInterface;
use Spline\Framework\Inertia\Testing\InertiaPage;
use Spline\Http\ServerRequest;

final class InertiaModuleTest extends TestCase
{
    /** @param array<string, object> $services */
    private function app(array $services): AppInterface
    {
        $app = $this->createStub(AppInterface::class);
        $app->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
        $app->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);
        $app->method('session')->willThrowException(new \RuntimeException('Session is not available.'));

        return $app;
    }

    private function rootView(): RootViewInterface
    {
        return new CallableRootView(static fn (Page $page): string => Inertia::snippet($page));
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, object> $services
     */
    private function renderer(array $config, array $services): InertiaRenderer
    {
        $configurator = new ServiceConfigurator();
        (new InertiaModule())->services($configurator, $config);

        $renderer = $configurator->definitions[InertiaRenderer::class]($this->app($services));
        self::assertInstanceOf(InertiaRenderer::class, $renderer);

        return $renderer;
    }

    public function testTheModuleWiresTheRendererFromTheHostsRootViewAndSharedProps(): void
    {
        $shared = new class implements SharedPropsInterface {
            public function create(): array
            {
                return ['auth' => 'shared'];
            }
        };
        $renderer = $this->renderer(['version' => 'v9'], [RootViewInterface::class => $this->rootView(), SharedPropsInterface::class => $shared]);

        self::assertSame('v9', $renderer->version());

        $page = InertiaPage::fromResponse($renderer->render('X', ['a' => 1], new ServerRequest('GET', '/', [Header::INERTIA => 'true'])));
        self::assertSame(['auth' => 'shared', 'a' => 1], $page->props());
    }

    public function testSharedPropsAreOptionalAndAHostsFlashStoreIsUsed(): void
    {
        $store = new ArrayFlashStore();
        $renderer = $this->renderer([], [RootViewInterface::class => $this->rootView(), FlashStoreInterface::class => $store]);

        self::assertSame('', $renderer->version());
        self::assertSame($store, $renderer->flashStore());
    }

    public function testARootViewIsRequired(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(RootViewInterface::class);

        $this->renderer([], []);
    }

    public function testAVersionFileIsHashed(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'inertia');
        self::assertNotFalse($file);
        file_put_contents($file, 'build-7');

        try {
            $renderer = $this->renderer(['version_file' => $file], [RootViewInterface::class => $this->rootView()]);
            self::assertSame(md5('build-7'), $renderer->version());
        } finally {
            unlink($file);
        }
    }

    public function testAnUnknownConfigKeyIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        (new InertiaModule())->services(new ServiceConfigurator(), ['versoin' => 'x']);
    }

    public function testTheRendererIsRequestScopedAndAnsweredByBothIds(): void
    {
        $configurator = new ServiceConfigurator();
        (new InertiaModule())->services($configurator, []);

        // Shared, so a flash put on `$app->inertia()` is read by the page
        // `$this->inertia` renders in the same request.
        self::assertArrayHasKey(InertiaRenderer::class, $configurator->shared);
        self::assertArrayHasKey(InertiaRendererInterface::class, $configurator->definitions);

        $renderer = $this->renderer([], [RootViewInterface::class => $this->rootView()]);
        $app = $this->createStub(AppInterface::class);
        $app->method('get')->willReturn($renderer);

        self::assertSame($renderer, $configurator->definitions[InertiaRendererInterface::class]($app));
    }

    public function testTheModuleIsNamedInertia(): void
    {
        self::assertSame('inertia', (new InertiaModule())->name());
    }
}
