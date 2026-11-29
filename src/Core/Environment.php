<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

/**
 * Enum representing application environments.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
enum Environment: string
{
    case DEV = 'dev';
    case TEST = 'test';
    case PROD = 'prod';

    public function isDev(): bool
    {
        return self::DEV === $this;
    }

    public function isTest(): bool
    {
        return self::TEST === $this;
    }

    public function isProd(): bool
    {
        return self::PROD === $this;
    }
}
