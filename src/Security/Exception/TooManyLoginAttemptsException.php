<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * Exception thrown when the brute-force throttle rejects a login attempt.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class TooManyLoginAttemptsException extends AuthenticationException
{
    public function getMessageKey(): string
    {
        return 'Too many failed login attempts. Please try again later.';
    }
}
