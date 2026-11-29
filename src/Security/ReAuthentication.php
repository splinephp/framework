<?php

declare(strict_types=1);

namespace Spline\Framework\Security;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The session side of "please sign in again".
 *
 * When a signed-in user is denied an attribute a fresh login would grant
 * (IS_AUTHENTICATED_FULLY, IS_AUTHENTICATED_RECENTLY, …), the kernel records
 * the attribute here and sends them to the firewall's entry point, with the
 * page they were on saved as the target path. While a re-authentication is
 * pending, the login form authenticates even though a session exists, and a
 * successful login clears it.
 *
 * The login controller reads it so it shows the form to a signed-in user
 * instead of sending them on:
 *
 *     if (null !== $this->getUser() && !ReAuthentication::isPending($session, 'main')) {
 *         return Response::redirect('/');
 *     }
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class ReAuthentication
{
    /** Session key prefix, followed by the firewall name. */
    public const string PENDING_KEY = '_security.reauthentication.';

    public static function isPending(SessionInterface $session, string $firewallName): bool
    {
        return null !== self::pendingAttribute($session, $firewallName);
    }

    /**
     * The attribute the user is logging in again for, or null when no
     * re-authentication is pending.
     */
    public static function pendingAttribute(SessionInterface $session, string $firewallName): ?string
    {
        $attribute = $session->get(self::PENDING_KEY.$firewallName);

        return \is_string($attribute) && '' !== $attribute ? $attribute : null;
    }

    /** The session key holding the page to return to after logging in. */
    public static function targetPathKey(string $firewallName): string
    {
        return '_security.'.$firewallName.'.target_path';
    }

    private function __construct()
    {
    }
}
