<?php

declare(strict_types=1);

namespace Spline\Framework\DependencyInjection;

/**
 * Read-only access to container parameters.
 *
 * Kept separate from the full application contract so components that only
 * need to look parameters up can depend on the narrow interface.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface ParameterAccessorInterface
{
    public function hasParameter(string $name): bool;
}
