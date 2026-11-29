<?php

declare(strict_types=1);

namespace Spline\Framework\Security;

use Spline\Framework\Security\Token\TokenInterface;

/**
 * @author    Maarten Thiebou
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface AuthenticationTrustResolverInterface
{
    /**
     * Trust-level authorization attributes, usable in access-control rule roles
     * and #[IsGranted] groups. Unlike ROLE_* attributes they are decided by the
     * kind of authentication behind the token, not the user's role list.
     */
    public const IS_AUTHENTICATED_FULLY = 'IS_AUTHENTICATED_FULLY';
    public const IS_AUTHENTICATED_REMEMBERED = 'IS_AUTHENTICATED_REMEMBERED';
    public const IS_AUTHENTICATED = 'IS_AUTHENTICATED';
    public const IS_IMPERSONATOR = 'IS_IMPERSONATOR';

    /**
     * The user proved who they are within the recent-authentication window
     * (two hours unless configured): a fresh login, not a remember-me cookie.
     */
    public const IS_AUTHENTICATED_RECENTLY = 'IS_AUTHENTICATED_RECENTLY';

    /**
     * As IS_AUTHENTICATED_RECENTLY, within the very-recent window (five
     * minutes unless configured) — for deleting an account, changing an email.
     */
    public const IS_AUTHENTICATED_VERY_RECENTLY = 'IS_AUTHENTICATED_VERY_RECENTLY';

    /**
     * The trust-level attributes a fresh interactive login satisfies, so a
     * signed-in user denied one of them is asked to log in again rather than
     * refused.
     */
    public const STEP_UP_ATTRIBUTES = [
        self::IS_AUTHENTICATED_FULLY,
        self::IS_AUTHENTICATED_RECENTLY,
        self::IS_AUTHENTICATED_VERY_RECENTLY,
    ];

    /**
     * Resolves whether the passed token implementation is authenticated.
     */
    public function isAuthenticated(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * Resolves whether the passed token implementation is authenticated
     * using remember-me capabilities.
     */
    public function isRememberMe(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * Resolves whether the passed token implementation is fully authenticated
     * (an interactive login this request/session, not a remember-me cookie).
     */
    public function isFullFledged(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * Resolves whether the passed token is fully authenticated and its latest
     * authentication proof is inside the recent-authentication window.
     */
    public function isAuthenticatedRecently(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * As isAuthenticatedRecently(), inside the very-recent window.
     */
    public function isAuthenticatedVeryRecently(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * Resolves whether the passed token is an impersonation (switch-user) token.
     */
    public function isImpersonator(#[\SensitiveParameter] ?TokenInterface $token = null): bool;

    /**
     * Decide a trust-level attribute against the token.
     *
     * @return bool|null true/false when $attribute is one of the trust-level
     *                   attributes (IS_AUTHENTICATED_*, IS_IMPERSONATOR); null
     *                   when it is not — signalling the caller to fall back to
     *                   ordinary role-membership checks
     */
    public function grants(string $attribute, #[\SensitiveParameter] ?TokenInterface $token = null): ?bool;
}
