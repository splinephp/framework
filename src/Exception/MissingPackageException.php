<?php

declare(strict_types=1);

namespace Spline\Framework\Exception;

/**
 * An optional feature was used without the Composer package it needs.
 *
 * Two-factor authentication, its QR codes, the JWT authenticator and "Sign in
 * with Google" rely on packages listed under `suggest` rather than `require`,
 * so applications that do not use them do not install them. The feature's
 * class checks for its package when it is constructed and throws this with the
 * command that fixes it.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class MissingPackageException extends \LogicException
{
    /**
     * Throws when $class is not available.
     *
     * @param string $class   a class from the package, checked with class_exists()
     * @param string $package the Composer package that provides it, e.g. "firebase/php-jwt"
     * @param string $feature what needs it, e.g. "The JWT authenticator"
     *
     * @throws self
     */
    public static function assertInstalled(string $class, string $package, string $feature): void
    {
        if (!class_exists($class)) {
            throw new self(\sprintf('%s needs the %s package. Install it with: composer require %s', $feature, $package, $package));
        }
    }
}
