<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Module\Defs;

final class Greeter implements GreeterInterface
{
    public function __construct(public readonly string $word)
    {
    }
}
