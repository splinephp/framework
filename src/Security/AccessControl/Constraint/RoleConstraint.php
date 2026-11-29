<?php

declare(strict_types=1);

namespace Spline\Framework\Security\AccessControl\Constraint;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AccessControl\AccessRule;
use Spline\Framework\Security\AccessControl\RequestMatcher;
use Spline\Framework\Security\AccessControl\RoleAttributeEvaluator;
use Spline\Framework\Security\AccessControl\RuleConstraintInterface;
use Spline\Framework\Security\Token\TokenInterface;

/**
 * Requires the token to satisfy at least one of the rule's roles.
 *
 * "Roles" here may be ordinary ROLE_* attributes or trust-level attributes
 * (IS_AUTHENTICATED_FULLY, IS_IMPERSONATOR, …). The decision — and the
 * authn-vs-authz split (log-in/step-up vs hard 403) — is delegated to the
 * shared RoleAttributeEvaluator so path rules and #[IsGranted] behave alike.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class RoleConstraint implements RuleConstraintInterface
{
    public function __construct(private readonly RoleAttributeEvaluator $evaluator)
    {
    }

    public function assert(AccessRule $rule, ServerRequestInterface $request, ?TokenInterface $token): void
    {
        if ([] === $rule->roles) {
            return;
        }

        $this->evaluator->assert(
            $rule->roles,
            $token,
            'path: '.RequestMatcher::securityPath($request->getUri()),
        );
    }
}
