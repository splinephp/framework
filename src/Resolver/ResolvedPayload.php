<?php

declare(strict_types=1);

namespace Spline\Framework\Resolver;

use Spline\Framework\Form\ValidationResult;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final readonly class ResolvedPayload
{
    public function __construct(
        public object $payload,
        public ValidationResult $validationResult,
    ) {
    }
}
