<?php

declare(strict_types=1);

namespace Spline\Framework\Security;

/**
 * Security Configurator.
 *
 * Fluent API for declaring the three things the Kernel actually consumes:
 * firewalls, access-control rules, and the role hierarchy.
 *
 * Pattern syntax (firewalls and access-control rules) is plain — NOT regex —
 * to avoid ReDoS risk:
 *  - A path-like pattern (`/admin`, `/api`) does prefix matching against the
 *    request path. A leading slash is added automatically if missing.
 *  - A `value:position` pattern matches when the URL segment at the given
 *    zero-indexed position equals `value`. E.g. `api:0` matches `/api/...`,
 *    `users:1` matches `/api/users/...`.
 *
 * Usage:
 * ```php
 * return function (SecurityConfigurator $security): void {
 *     $security
 *         ->firewall('main', [
 *             'pattern' => '/',                  // prefix match on path
 *             'authenticators' => ['form_login'],
 *             'entry_point' => '/login',
 *         ])
 *         ->accessControl('/admin', ['ROLE_ADMIN'])
 *         ->accessControl('api:0', ['ROLE_API_USER'])
 *         ->publicPath('/contact')            // reachable without signing in
 *         ->roleHierarchy([
 *             'ROLE_ADMIN' => ['ROLE_USER'],
 *         ]);
 * };
 * ```
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class SecurityConfigurator
{
    /**
     * Marks a path as reachable without authentication, while keeping it inside
     * its firewall — the alternative is a second firewall with
     * `security => false`, which also switches off CSRF enforcement and the
     * authenticators for that path.
     *
     * A session that is already authenticated still authenticates normally on
     * these paths, so `getUser()` works and CSRF is still enforced for it.
     */
    public const PUBLIC_ACCESS = 'PUBLIC_ACCESS';

    /** @var array<string, array<string, mixed>> */
    public array $firewalls = [];

    /** @var list<array<string, mixed>> */
    public array $accessControlRules = [];

    /** @var array<string, list<string>> */
    public array $roleHierarchyConfig = [];

    public ?RoleHierarchy $roleHierarchy = null;

    /** When true, a request matching no access-control rule is denied (fail-closed). */
    public bool $denyUnmatched = false;

    /** @var array<string, array<string, mixed>> Rate limiter name => symfony/rate-limiter options */
    public array $rateLimiters = [];

    public int $recentAuthenticationLifetime = AuthenticationTrustResolver::DEFAULT_RECENT_LIFETIME;

    public int $veryRecentAuthenticationLifetime = AuthenticationTrustResolver::DEFAULT_VERY_RECENT_LIFETIME;

    /**
     * Configure a firewall.
     *
     * @param array<string, mixed> $config
     */
    public function firewall(string $name, array $config): self
    {
        $this->firewalls[$name] = $config;

        return $this;
    }

    /**
     * Add multiple firewalls at once.
     *
     * @param array<string, array<string, mixed>> $firewalls
     */
    public function firewalls(array $firewalls): self
    {
        foreach ($firewalls as $name => $config) {
            $this->firewall($name, $config);
        }

        return $this;
    }

    /**
     * Add an access control rule.
     *
     * @param string                  $path    Plain pattern, NOT regex. Either a path prefix
     *                                         (`/admin`) or a `segment:position` match (`api:0`).
     *                                         See class docblock for syntax details.
     * @param array<int, string>      $roles
     * @param array<int, string>|null $methods
     * @param array<string, mixed>    $options
     */
    public function accessControl(
        string $path,
        array $roles = [],
        ?array $methods = null,
        array $options = [],
    ): self {
        $rule = array_merge($options, [
            'path' => $path,
            'roles' => $roles,
        ]);

        if (null !== $methods) {
            $rule['methods'] = $methods;
        }

        $this->accessControlRules[] = $rule;

        return $this;
    }

    /**
     * Allow anonymous access to a path inside a firewall.
     *
     * Shorthand for `accessControl($path, [self::PUBLIC_ACCESS])`.
     *
     * @param string                  $path    Plain pattern, NOT regex — same syntax as accessControl()
     * @param array<int, string>|null $methods Restrict the exemption to these methods
     * @param array<string, mixed>    $options Extra rule options; `firewall` scopes the exemption to
     *                                         requests handled by that firewall, so a broad pattern
     *                                         (e.g. '/') cannot waive the login redirect for paths
     *                                         served by a stricter firewall
     */
    public function publicPath(string $path, ?array $methods = null, array $options = []): self
    {
        return $this->accessControl($path, [self::PUBLIC_ACCESS], $methods, $options);
    }

    /**
     * Add multiple access control rules at once.
     *
     * @param array<int, array<string, mixed>> $rules
     */
    public function accessControlRules(array $rules): self
    {
        foreach ($rules as $rule) {
            $this->accessControlRules[] = $rule;
        }

        return $this;
    }

    /**
     * Configure role hierarchy.
     *
     * @param array<string, list<string>> $hierarchy
     */
    public function roleHierarchy(array $hierarchy): self
    {
        $this->roleHierarchyConfig = $hierarchy;
        $this->roleHierarchy = new RoleHierarchy($hierarchy);

        return $this;
    }

    /**
     * Deny any request that matches no access-control rule (fail-closed).
     *
     * Off by default: Spline lets unmatched requests through and relies on the
     * firewall for authentication. Turning this on makes access-control
     * allow-listed — every reachable path must be covered by a rule (or a
     * publicPath()), otherwise anonymous visitors are sent to log in and
     * authenticated ones get a 403. Pair with explicit publicPath() rules for
     * assets and public pages.
     */
    public function denyUnmatchedRequests(bool $deny = true): self
    {
        $this->denyUnmatched = $deny;

        return $this;
    }

    public function deniesUnmatchedRequests(): bool
    {
        return $this->denyUnmatched;
    }

    /**
     * Declare a rate limiter, by name, for a firewall's `rate_limit` option or
     * a route's `#[RateLimit]` attribute to refer to.
     *
     * The options are symfony/rate-limiter's own, validated when the limiter
     * is first built: `policy` (`fixed_window`, `sliding_window`,
     * `token_bucket`, `no_limit`), `limit`, `interval` (`'15 minutes'`) and,
     * for a token bucket, `rate` (`['interval' => '1 minute', 'amount' => 10]`).
     *
     *     $security->rateLimiter('login', [
     *         'policy'   => 'sliding_window',
     *         'limit'    => 5,
     *         'interval' => '15 minutes',
     *     ]);
     *
     * @param array<string, mixed> $options
     */
    public function rateLimiter(string $name, array $options): self
    {
        if ('' === $name) {
            throw new \InvalidArgumentException('A rate limiter needs a name.');
        }
        if (!isset($options['policy']) || !\is_string($options['policy'])) {
            throw new \InvalidArgumentException(sprintf('Rate limiter "%s" must declare a "policy".', $name));
        }

        $this->rateLimiters[$name] = $options;

        return $this;
    }

    /**
     * How long a login counts for IS_AUTHENTICATED_RECENTLY and
     * IS_AUTHENTICATED_VERY_RECENTLY, in seconds. Two hours and five minutes
     * unless set.
     *
     *     $security->recentAuthentication(recent: 3_600, veryRecent: 60);
     */
    public function recentAuthentication(
        int $recent = AuthenticationTrustResolver::DEFAULT_RECENT_LIFETIME,
        int $veryRecent = AuthenticationTrustResolver::DEFAULT_VERY_RECENT_LIFETIME,
    ): self {
        if ($recent < 1 || $veryRecent < 1) {
            throw new \InvalidArgumentException('Recent-authentication lifetimes must be at least one second.');
        }

        $this->recentAuthenticationLifetime = $recent;
        $this->veryRecentAuthenticationLifetime = $veryRecent;

        return $this;
    }

    public function getRecentAuthenticationLifetime(): int
    {
        return $this->recentAuthenticationLifetime;
    }

    public function getVeryRecentAuthenticationLifetime(): int
    {
        return $this->veryRecentAuthenticationLifetime;
    }

    /** @return array<string, array<string, mixed>> */
    public function getRateLimiters(): array
    {
        return $this->rateLimiters;
    }

    /** @return array<string, array<string, mixed>> */
    public function getFirewalls(): array
    {
        return $this->firewalls;
    }

    /** @return list<array<string, mixed>> */
    public function getAccessControlRules(): array
    {
        return $this->accessControlRules;
    }

    public function getRoleHierarchy(): RoleHierarchy
    {
        return $this->roleHierarchy ??= new RoleHierarchy($this->roleHierarchyConfig);
    }
}
