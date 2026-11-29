<?php

declare(strict_types=1);

namespace Spline\Framework\Security;

use Psr\Clock\ClockInterface;
use Spline\Framework\Security\Token\RememberMeToken;
use Spline\Framework\Security\Token\SwitchUserToken;
use Spline\Framework\Security\Token\TokenInterface;

/**
 * @author    Maarten Thiebou
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class AuthenticationTrustResolver implements AuthenticationTrustResolverInterface
{
    /** Two hours: how long a login counts as recent unless configured. */
    public const int DEFAULT_RECENT_LIFETIME = 7_200;

    /** Five minutes: how long a login counts as very recent unless configured. */
    public const int DEFAULT_VERY_RECENT_LIFETIME = 300;

    /**
     * @param int $recentLifetime     seconds a login counts as recent
     * @param int $veryRecentLifetime seconds a login counts as very recent
     */
    public function __construct(
        private readonly int $recentLifetime = self::DEFAULT_RECENT_LIFETIME,
        private readonly int $veryRecentLifetime = self::DEFAULT_VERY_RECENT_LIFETIME,
        private readonly ?ClockInterface $clock = null,
    ) {
        if ($recentLifetime < 1 || $veryRecentLifetime < 1) {
            throw new \InvalidArgumentException('Recent-authentication lifetimes must be at least one second.');
        }
    }

    public function isAuthenticated(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return (bool) ($token && $token->getUser());
    }

    public function isRememberMe(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return $token instanceof RememberMeToken;
    }

    public function isFullFledged(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return $this->isAuthenticated($token) && !$this->isRememberMe($token);
    }

    public function isAuthenticatedRecently(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return $this->provenWithin($token, $this->recentLifetime);
    }

    public function isAuthenticatedVeryRecently(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return $this->provenWithin($token, $this->veryRecentLifetime);
    }

    /**
     * Whether the token's latest proof is at most $seconds old. A remembered
     * token never is: whoever holds the browser holds the cookie.
     */
    private function provenWithin(#[\SensitiveParameter] ?TokenInterface $token, int $seconds): bool
    {
        if (!$this->isFullFledged($token) || null === $token) {
            return false;
        }

        $proofs = $token->getAuthenticationProofs();

        if ([] === $proofs) {
            return false;
        }

        $now = $this->clock?->now()->getTimestamp() ?? time();

        return $now - max($proofs) <= $seconds;
    }

    public function isImpersonator(#[\SensitiveParameter] ?TokenInterface $token = null): bool
    {
        return $token instanceof SwitchUserToken;
    }

    public function grants(string $attribute, #[\SensitiveParameter] ?TokenInterface $token = null): ?bool
    {
        return match ($attribute) {
            self::IS_AUTHENTICATED_FULLY => $this->isFullFledged($token),
            // "remembered" is satisfied by a full login too — a stronger
            // authentication always covers a weaker requirement.
            self::IS_AUTHENTICATED_REMEMBERED => $this->isFullFledged($token) || $this->isRememberMe($token),
            self::IS_AUTHENTICATED => $this->isAuthenticated($token),
            self::IS_IMPERSONATOR => $this->isImpersonator($token),
            self::IS_AUTHENTICATED_RECENTLY => $this->isAuthenticatedRecently($token),
            self::IS_AUTHENTICATED_VERY_RECENTLY => $this->isAuthenticatedVeryRecently($token),
            default => null,
        };
    }
}
