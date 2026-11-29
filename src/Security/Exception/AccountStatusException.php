<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * Base exception for account status related authentication failures.
 *
 * @author    Maarten Thiebou
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class AccountStatusException extends AuthenticationException
{
    public function getMessageKey(): string
    {
        return 'Account status prevents authentication.';
    }
}
