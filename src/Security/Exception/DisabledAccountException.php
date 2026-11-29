<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * Exception thrown when attempting to authenticate with a disabled account.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class DisabledAccountException extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Your account has been disabled. Please contact an administrator.';
    }
}
