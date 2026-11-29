<?php

declare(strict_types=1);

use Spline\Framework\Inertia\InertiaModule;
use Spline\Framework\Tests\App\Module\Bare\BareModule;
use Spline\Framework\Tests\App\Module\Demo\DemoModule;

return [
    DemoModule::class => ['per_page' => 25],
    BareModule::class,
    InertiaModule::class => ['version' => 'test-assets'],
];
