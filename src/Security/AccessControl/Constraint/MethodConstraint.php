<?php

declare(strict_types=1);

namespace Spline\Framework\Security\AccessControl\Constraint;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AccessControl\AccessRule;
use Spline\Framework\Security\AccessControl\RequestMatcher;
use Spline\Framework\Security\AccessControl\RuleConstraintInterface;
use Spline\Framework\Security\Token\TokenInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;

/**
 * Rejects requests whose HTTP method is outside the rule's `methods` list.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class MethodConstraint implements RuleConstraintInterface
{
    public function assert(AccessRule $rule, ServerRequestInterface $request, ?TokenInterface $token): void
    {
        if ([] === $rule->methods || $rule->matchesMethod($request->getMethod())) {
            return;
        }

        throw new MethodNotAllowedException($rule->methods, 'Method not allowed for this path: '.RequestMatcher::securityPath($request->getUri()));
    }
}
