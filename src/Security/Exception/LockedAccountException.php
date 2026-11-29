<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * Exception thrown when attempting to authenticate with a locked account.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class LockedAccountException extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Your account has been locked. Please contact an administrator.';
    }
}
