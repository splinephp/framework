<?php

declare(strict_types=1);

namespace Spline\Framework\Resolver;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface MapFilterInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self;
}
