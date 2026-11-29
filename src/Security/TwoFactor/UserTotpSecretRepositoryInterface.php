<?php

declare(strict_types=1);

namespace Spline\Framework\Security\TwoFactor;

use Spline\Framework\Security\User\UserInterface;

/**
 * Interface for TOTP Secret Repository.
 *
 * Provides contract for accessing and managing user TOTP secrets
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface UserTotpSecretRepositoryInterface
{
    /**
     * Find TOTP secret by user.
     */
    public function findByUser(UserInterface $user): ?UserTotpSecretInterface;

    /**
     * Check if user has 2FA enabled.
     */
    public function isEnabledForUser(UserInterface $user): bool;
}
