<?php

declare(strict_types=1);

namespace Spline\Framework\Security\AccessControl;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AccessControl\Constraint\ChannelConstraint;
use Spline\Framework\Security\AccessControl\Constraint\IpConstraint;
use Spline\Framework\Security\AccessControl\Constraint\MethodConstraint;
use Spline\Framework\Security\AccessControl\Constraint\RoleConstraint;
use Spline\Framework\Security\AuthenticationTrustResolver;
use Spline\Framework\Security\AuthenticationTrustResolverInterface;
use Spline\Framework\Security\Exception\AccessDeniedException;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\RoleHierarchy;
use Spline\Framework\Security\Token\TokenInterface;

/**
 * The rule engine behind path- and attribute-based authorization.
 *
 * Owns the one place where access-control rules are interpreted; the three
 * enforcement entry points in the AppSecurity trait (public-path exemption,
 * path rules, #[IsGranted] route attributes) all delegate here, so matching
 * and role semantics cannot drift apart.
 *
 * Rules are validated into AccessRule objects at construction — a malformed
 * rule aborts boot instead of being silently skipped (which would fail open).
 *
 * Enforcement semantics:
 *  - Rules are evaluated in declaration order.
 *  - PUBLIC_ACCESS rules never grant or restrict anything during enforce();
 *    they only waive the login redirect (isPublic()).
 *  - The first non-public rule whose path pattern matches decides the
 *    request: every registered constraint runs against it, then evaluation
 *    stops. Later rules are not consulted.
 *  - A request matching no rule proceeds (authorization abstains; the
 *    firewall still controls authentication).
 *
 * Custom constraints (registerConstraint) run after the built-in ones for
 * every matched rule and read their configuration from AccessRule::$extra.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class AccessDecisionEngine
{
    /** @var list<AccessRule> */
    private array $rules = [];

    /** @var list<RuleConstraintInterface> */
    private array $constraints;

    private readonly RoleAttributeEvaluator $roleEvaluator;

    /**
     * @param array<int, array<string, mixed>> $rules         access-control rules as plain config arrays
     * @param bool                             $denyByDefault when true, a request matching no rule is denied
     *                                                        (fail-closed) instead of allowed (fail-open, the default)
     */
    public function __construct(
        array $rules,
        private readonly ?RoleHierarchy $roleHierarchy = null,
        ?AuthenticationTrustResolverInterface $trustResolver = null,
        private readonly bool $denyByDefault = false,
    ) {
        foreach ($rules as $rule) {
            $this->rules[] = AccessRule::fromArray($rule);
        }

        $this->roleEvaluator = new RoleAttributeEvaluator(
            $roleHierarchy,
            $trustResolver ?? new AuthenticationTrustResolver(),
        );

        // Order matters: method, channel, IP, then roles — so e.g. a wrong
        // method 405s before a missing login redirects.
        $this->constraints = [
            new MethodConstraint(),
            new ChannelConstraint(),
            new IpConstraint(),
            new RoleConstraint($this->roleEvaluator),
        ];
    }

    public function registerConstraint(RuleConstraintInterface $constraint): self
    {
        $this->constraints[] = $constraint;

        return $this;
    }

    /**
     * Whether an access-control rule declares this request public.
     *
     * A rule may narrow the exemption to certain methods, so that e.g. a page
     * is readable anonymously while writing to it still requires a login.
     *
     * A rule may also be scoped to one firewall via its `firewall` option, so
     * a broad pattern (a site-wide '/') cannot waive the login redirect for
     * requests handled by a stricter firewall (e.g. an admin panel's).
     */
    public function isPublic(ServerRequestInterface $request, ?string $firewallName = null): bool
    {
        $path = RequestMatcher::securityPath($request->getUri());

        foreach ($this->rules as $rule) {
            if ($rule->isPublic()
                && (null === $rule->firewall || $rule->firewall === $firewallName)
                && $rule->matchesPath($path)
                && $rule->matchesMethod($request->getMethod())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Enforce the path-based access-control rules against this request.
     *
     * @throws AuthenticationException when the matched rule requires a login
     * @throws AccessDeniedException   when the authenticated user is not allowed
     */
    public function enforce(ServerRequestInterface $request, ?TokenInterface $token, ?string $firewallName = null): void
    {
        $path = RequestMatcher::securityPath($request->getUri());
        $publicMatched = false;

        foreach ($this->rules as $rule) {
            // A rule scoped to one firewall applies only there. With the
            // firewall unknown (a caller outside the request flow) scoped
            // rules still apply, so a missing name never widens access.
            if (null !== $rule->firewall && null !== $firewallName && $rule->firewall !== $firewallName) {
                continue;
            }

            if (!$rule->matchesPath($path)) {
                continue;
            }

            // A PUBLIC_ACCESS rule only waives the authentication redirect
            // (see isPublic()); it neither grants nor restricts anything
            // here, so later rules still get their say. It does count as a
            // match for deny-by-default below: a path declared public is
            // explicitly allowed, not unmatched.
            if ($rule->isPublic()) {
                $publicMatched = $publicMatched || $rule->matchesMethod($request->getMethod());

                continue;
            }

            foreach ($this->constraints as $constraint) {
                $constraint->assert($rule, $request, $token);
            }

            return; // Rule matched and passed
        }

        // No rule matched. Fail-open (allow) by default — the firewall still
        // governs authentication. When deny-by-default is enabled the request
        // is refused instead: unauthenticated visitors are sent to log in,
        // authenticated ones get a hard 403.
        if ($this->denyByDefault && !$publicMatched) {
            $this->roleEvaluator->assert(
                [AuthenticationTrustResolverInterface::IS_AUTHENTICATED],
                $token,
                'path: '.$path.' (no access-control rule matched; deny-by-default is on)',
            );

            throw new AccessDeniedException(sprintf('No access-control rule matched %s and deny-by-default is on.', $path));
        }
    }

    /**
     * Enforce #[IsGranted] role groups collected from route defaults.
     *
     * Every group (one per #[IsGranted]) must be satisfied (AND); within a
     * group, holding any one of the listed roles is enough (OR).
     *
     * Attributes may be ordinary roles or trust-level attributes
     * (IS_AUTHENTICATED_FULLY, IS_IMPERSONATOR, …); both are handled uniformly
     * by the shared RoleAttributeEvaluator.
     *
     * A group carrying a `methods` list only applies to those HTTP methods;
     * groups without one apply to every method.
     *
     * @param array<int, string|array<int|string, mixed>> $roleGroups
     *
     * @throws AuthenticationException when authentication (or a stronger one) is required
     * @throws AccessDeniedException   when a group is not satisfied
     */
    public function enforceRoleGroups(array $roleGroups, ?TokenInterface $token, ?string $method = null): void
    {
        $method = null === $method ? null : strtoupper($method);

        foreach ($roleGroups as $group) {
            $methods = \is_array($group) ? ($group['methods'] ?? []) : [];

            // Skip only on a definite mismatch: with an unknown request method
            // the check still runs, so a missing method never widens access.
            if ([] !== $methods && null !== $method && !\in_array($method, $methods, true)) {
                continue;
            }

            $roles = \is_array($group) ? ($group['roles'] ?? $group) : $group;

            // The (array) cast accepts a group given as a single role;
            // array_values normalises string keys to a list.
            $this->roleEvaluator->assert(array_values((array) $roles), $token, 'route');
        }
    }

    /**
     * Whether the token satisfies any one of the given attributes, without
     * throwing. Attributes may be ordinary roles (resolved through the role
     * hierarchy) or trust-level attributes (IS_AUTHENTICATED_FULLY,
     * IS_IMPERSONATOR, …), exactly as in access-control rules and #[IsGranted].
     *
     * Exposed for callers that must decide rather than enforce — the
     * switch-user gate, and templates hiding controls a user cannot use.
     *
     * @param list<string> $orGroup
     */
    public function isGranted(array $orGroup, #[\SensitiveParameter] ?TokenInterface $token): bool
    {
        return $this->roleEvaluator->isGranted($orGroup, $token);
    }
}
