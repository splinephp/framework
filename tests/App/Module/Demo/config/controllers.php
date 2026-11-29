<?php

declare(strict_types=1);

use Spline\Framework\Tests\App\Module\Demo\Controller\DemoModuleController;
use Spline\Framework\Tests\App\Module\Demo\DemoService;

return [
    DemoModuleController::class => [
        DemoService::class,
    ],
];
