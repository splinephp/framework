<?php

declare(strict_types=1);

namespace Spline\Framework\Security\User;

/**
 * Marker interface for users whose accounts can expire.
 *
 * Implement this on your User entity if you want {@see UserChecker} to block
 * authentication for expired accounts.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface ExpirableUserInterface extends UserInterface
{
    public function isAccountExpired(): bool;

    public function getAccountExpiresAt(): ?\DateTimeImmutable;
}
