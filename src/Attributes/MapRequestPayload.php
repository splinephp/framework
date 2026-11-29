<?php

declare(strict_types=1);

namespace Spline\Framework\Attributes;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
class MapRequestPayload
{
    public function __construct(
        public ?string $name = null,
        public bool $throwOnError = true,
    ) {
    }
}
