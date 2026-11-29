<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

/**
 * An authenticator whose success proves the user interactively.
 *
 * The kernel stamps each method returned here, with the current time, on the
 * token it creates — the proofs `IS_AUTHENTICATED_RECENTLY` and
 * `IS_AUTHENTICATED_VERY_RECENTLY` are decided from. An authenticator that
 * does not implement this proves nothing recent: a remember-me cookie, a bearer
 * token minted elsewhere.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface AuthenticationMethodsInterface
{
    /**
     * @return list<string> {@see \Spline\Framework\Security\AuthenticationMethod} names
     */
    public function authenticationMethods(): array;
}
