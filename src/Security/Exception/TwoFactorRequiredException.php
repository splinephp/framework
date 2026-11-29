<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

use Spline\Framework\Security\User\UserInterface;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class TwoFactorRequiredException extends AuthenticationException
{
    public function __construct(UserInterface $user, string $message = 'Two-factor authentication required')
    {
        parent::__construct($message);
        $this->setUser($user);
    }

    public function getUser(): UserInterface
    {
        $user = parent::getUser();
        assert(null !== $user);

        return $user;
    }
}
