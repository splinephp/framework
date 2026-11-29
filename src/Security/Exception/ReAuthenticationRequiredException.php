<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * The user is signed in, but not strongly or recently enough for what they
 * asked: logging in again would grant it.
 *
 * On a session firewall with an entry point the kernel answers it by sending
 * the user to log in again and back to the page afterwards. Anywhere else it
 * is an ordinary AuthenticationException, answered with 401.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class ReAuthenticationRequiredException extends AuthenticationException
{
    public function __construct(
        private readonly string $attribute,
        string $message = 'Authentication required.',
    ) {
        parent::__construct($message);
    }

    /** The attribute a fresh login would satisfy, e.g. IS_AUTHENTICATED_RECENTLY. */
    public function getAttribute(): string
    {
        return $this->attribute;
    }

    public function getMessageKey(): string
    {
        return 'Please sign in again to continue.';
    }
}
