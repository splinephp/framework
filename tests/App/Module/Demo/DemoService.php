<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Module\Demo;

final class DemoService
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(public readonly array $config)
    {
    }
}
