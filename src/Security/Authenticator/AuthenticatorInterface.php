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
 *
 * @see       https://github.com/symfony/security-http
 *
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface AuthenticatorInterface
{
    public function supports(ServerRequestInterface $request): bool;

    public function authenticate(ServerRequestInterface $request): UserInterface;

    public function createToken(UserInterface $user, string $firewallName): TokenInterface;

    public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface;
}
