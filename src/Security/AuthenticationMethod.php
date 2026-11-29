<?php

declare(strict_types=1);

namespace Spline\Framework\Security;

/**
 * Names for the ways a user can prove who they are, as RFC 8176 spells them.
 *
 * A token records, per method, when it was last proven
 * ({@see Token\TokenInterface::getAuthenticationProofs()}); that is what
 * `IS_AUTHENTICATED_RECENTLY` and `IS_AUTHENTICATED_VERY_RECENTLY` read.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8176
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class AuthenticationMethod
{
    /** A password the user typed. */
    public const string PASSWORD = 'pwd';

    /** A one-time password, such as a TOTP code or a backup code. */
    public const string ONE_TIME_PASSWORD = 'otp';

    /** A hardware-secured key, such as a passkey on a security key. */
    public const string HARDWARE_KEY = 'hwk';

    private function __construct()
    {
    }
}
