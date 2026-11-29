<?php

declare(strict_types=1);

use Spline\Framework\Tests\App\Module\Demo\DemoModule;

// Two entries resolving to the same module name ("demo").
return [
    DemoModule::class,
    DemoModule::class,
];
