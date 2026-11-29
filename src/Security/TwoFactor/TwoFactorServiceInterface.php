<?php

declare(strict_types=1);

namespace Spline\Framework\Security\TwoFactor;

use Spline\Framework\Security\User\UserInterface;

/**
 * Interface for Two-Factor Authentication Services.
 *
 * Defines contract for 2FA implementations (TOTP, SMS, Email, etc.)
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface TwoFactorServiceInterface
{
    /**
     * Generate a new 2FA secret for a user.
     *
     * @throws \RuntimeException If 2FA is already enabled
     */
    public function generateSecret(UserInterface $user): TwoFactorSecret;

    /**
     * Verify a 2FA code for a user. A wrong code returns false.
     *
     * @throws TwoFactorException When the secret is locked out after too many failures
     */
    public function verifyCode(#[\SensitiveParameter] TwoFactorSecret $secret, string $code): bool;

    /**
     * Enable 2FA for a user after verifying a code. A wrong code returns false.
     *
     * @throws TwoFactorException If 2FA is already enabled, or the secret is locked out
     */
    public function enableTwoFactor(#[\SensitiveParameter] TwoFactorSecret $secret, string $code): bool;

    /**
     * Disable 2FA for a user.
     */
    public function disableTwoFactor(UserInterface $user): void;

    /**
     * Check if 2FA is enabled for a user.
     */
    public function isTwoFactorEnabled(UserInterface $user): bool;

    /**
     * Get 2FA secret for a user.
     */
    public function getTwoFactorSecret(UserInterface $user): ?TwoFactorSecret;

    /**
     * Verify a backup code. A wrong code returns false and counts as a failed attempt.
     *
     * @throws TwoFactorException When the secret is locked out after too many failures
     */
    public function verifyBackupCode(#[\SensitiveParameter] TwoFactorSecret $secret, string $code): bool;

    /**
     * Regenerate backup codes.
     *
     * @return array<string> New backup codes (plaintext, only shown once)
     *
     * @throws \RuntimeException If 2FA is not enabled
     */
    public function regenerateBackupCodes(#[\SensitiveParameter] TwoFactorSecret $secret): array;
}
