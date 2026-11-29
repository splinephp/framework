<?php

declare(strict_types=1);

use Spline\Framework\Tests\App\Module\Demo\DemoModule;

// Three mistakes at once: an unknown class, and a duplicate name.
return [
    'Spline\Framework\Tests\App\Module\DoesNotExist\NopeModule',
    DemoModule::class,
    DemoModule::class => ['per_page' => 1],
];
