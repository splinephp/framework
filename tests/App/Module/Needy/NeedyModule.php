<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Module\Needy;

use Spline\Framework\Module\AbstractModule;
use Spline\Framework\Tests\App\Module\Demo\DemoModule;

/**
 * Fixture module declaring a dependency, for requires() verification tests.
 */
final class NeedyModule extends AbstractModule
{
    public function requires(): array
    {
        return [DemoModule::class];
    }
}
