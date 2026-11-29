<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\User\UserInterface;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
abstract class AbstractAuthenticator implements AuthenticatorInterface
{
    abstract public function supports(ServerRequestInterface $request): bool;

    abstract public function authenticate(ServerRequestInterface $request): UserInterface;

    abstract public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface;

    abstract public function createToken(UserInterface $user, string $firewallName): TokenInterface;
}
