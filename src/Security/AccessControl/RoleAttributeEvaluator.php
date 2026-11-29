<?php

declare(strict_types=1);

namespace Spline\Framework\Security\AccessControl;

use Spline\Framework\Security\AuthenticationTrustResolverInterface;
use Spline\Framework\Security\Exception\AccessDeniedException;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Exception\ReAuthenticationRequiredException;
use Spline\Framework\Security\RoleHierarchy;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\User\UserInterface;

/**
 * Decides whether a token satisfies an OR-group of authorization attributes,
 * where an attribute is either an ordinary role (checked against the user's
 * reachable roles) or a trust-level attribute (IS_AUTHENTICATED_FULLY,
 * IS_IMPERSONATOR, …) decided by the AuthenticationTrustResolver.
 *
 * Single source of truth for both path-based rules (via RoleConstraint) and
 * #[IsGranted] route groups (via AccessDecisionEngine::enforceRoleGroups), so
 * the two cannot drift apart — and so trust-level attributes work identically
 * wherever they appear.
 *
 * Failure is deliberately split:
 *  - not authenticated at all            → AuthenticationException (log in)
 *  - authenticated but the group needs a FULLER or more RECENT authentication
 *    than the current token (IS_AUTHENTICATED_FULLY on a remember-me cookie,
 *    IS_AUTHENTICATED_RECENTLY after the window passed)
 *                                        → ReAuthenticationRequiredException (step up)
 *  - authenticated, sufficient trust, but the role is simply missing
 *                                        → AccessDeniedException (hard 403)
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class RoleAttributeEvaluator
{
    public function __construct(
        private readonly ?RoleHierarchy $roleHierarchy,
        private readonly AuthenticationTrustResolverInterface $trustResolver,
    ) {
    }

    /**
     * @param list<string> $orGroup any one attribute satisfies the group
     */
    public function isGranted(array $orGroup, #[\SensitiveParameter] ?TokenInterface $token): bool
    {
        if ([] === $orGroup) {
            return true;
        }

        $reachableRoles = $this->reachableRoles($token);

        foreach ($orGroup as $attribute) {
            $trustVerdict = $this->trustResolver->grants($attribute, $token);

            if (true === $trustVerdict) {
                return true;
            }

            // null → not a trust attribute; decide it as an ordinary role.
            if (null === $trustVerdict && in_array($attribute, $reachableRoles, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $orGroup
     *
     * @throws AuthenticationException when authentication (or a stronger one) is required
     * @throws AccessDeniedException   when the authenticated user lacks the role
     */
    public function assert(array $orGroup, #[\SensitiveParameter] ?TokenInterface $token, string $context): void
    {
        if ([] === $orGroup || $this->isGranted($orGroup, $token)) {
            return;
        }

        if (!$this->trustResolver->isAuthenticated($token)) {
            throw new AuthenticationException(sprintf('Authentication required for %s', $context));
        }

        // Authenticated but not granted. If a fresh login would satisfy the
        // group — it names a full or recent authentication — ask the user to
        // step up rather than hard-denying.
        foreach (AuthenticationTrustResolverInterface::STEP_UP_ATTRIBUTES as $attribute) {
            if (in_array($attribute, $orGroup, true)) {
                throw new ReAuthenticationRequiredException($attribute, sprintf('%s required for %s', $attribute, $context));
            }
        }

        throw new AccessDeniedException(sprintf('Insufficient rights for %s. Required one of: %s', $context, implode(', ', $orGroup)));
    }

    /**
     * @return list<string>
     */
    private function reachableRoles(#[\SensitiveParameter] ?TokenInterface $token): array
    {
        $user = $token?->getUser();
        if (!$user instanceof UserInterface) {
            return [];
        }

        return $this->roleHierarchy?->getReachableRoles($user->getRoles()) ?? $user->getRoles();
    }
}
