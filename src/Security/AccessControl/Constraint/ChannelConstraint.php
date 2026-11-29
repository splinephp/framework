<?php

declare(strict_types=1);

namespace Spline\Framework\Security\AccessControl\Constraint;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AccessControl\AccessRule;
use Spline\Framework\Security\AccessControl\RuleConstraintInterface;
use Spline\Framework\Security\Exception\InsecureChannelException;
use Spline\Framework\Security\Token\TokenInterface;

/**
 * Enforces the rule's `requires_channel` option (currently only "https").
 *
 * An http request to an https-required path is upgraded with a redirect to the
 * https URL (like Symfony's ChannelListener), not hard-denied — the same
 * request over https is legitimate, so bouncing the user to an error page would
 * be wrong. The redirect is carried by InsecureChannelException and issued by
 * the exception handler.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class ChannelConstraint implements RuleConstraintInterface
{
    public function assert(AccessRule $rule, ServerRequestInterface $request, ?TokenInterface $token): void
    {
        if ('https' !== $rule->requiresChannel) {
            return;
        }

        $uri = $request->getUri();
        if ('https' === $uri->getScheme()) {
            return;
        }

        // Same URL over https on the default port. Preserving the path+query
        // means the redirect lands the user exactly where they intended.
        //
        // The host is taken from the request, which is only safe because the
        // kernel has already checked it against the trusted-hosts allowlist
        // (Kernel::createState() / handleAuthentication()) before access
        // control runs. Without that list an attacker-chosen Host header would
        // be reflected straight into this Location header.
        $secureUri = $uri->withScheme('https')->withPort(null);

        throw new InsecureChannelException((string) $secureUri);
    }
}
