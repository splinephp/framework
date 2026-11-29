<?php

declare(strict_types=1);

namespace Spline\Framework\Security\TwoFactor;

use Spline\Framework\Security\User\UserInterface;

/**
 * Interface for TOTP Secret Entity.
 *
 * Defines contract for managing user TOTP secrets
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface UserTotpSecretInterface extends TwoFactorSecret
{
    /**
     * Get the associated user.
     */
    public function getUser(): UserInterface;

    /**
     * Set the associated user.
     */
    public function setUser(UserInterface $user): void;

    /**
     * Get the TOTP secret.
     */
    public function getSecret(): string;

    /**
     * Set the TOTP secret.
     */
    public function setSecret(#[\SensitiveParameter] string $secret): void;

    /**
     * Check if 2FA is enabled.
     */
    public function isEnabled(): bool;

    /**
     * Set enabled status.
     */
    public function setEnabled(bool $enabled): void;

    /**
     * Check if 2FA is confirmed.
     */
    public function isConfirmed(): bool;

    /**
     * Set confirmed status.
     */
    public function setConfirmed(bool $confirmed): void;

    /**
     * Get last used timestamp.
     */
    public function getLastUsedAt(): ?\DateTimeImmutable;

    /**
     * Set last used timestamp.
     */
    public function setLastUsedAt(?\DateTimeImmutable $lastUsedAt): void;

    /**
     * Get failed attempts count.
     */
    public function getFailedAttempts(): int;

    /**
     * Increment failed attempts.
     */
    public function incrementFailedAttempts(): void;

    /**
     * Reset failed attempts.
     */
    public function resetFailedAttempts(): void;

    /**
     * Get the time-step (counter) of the last accepted TOTP code (replay guard).
     */
    public function getLastUsedCounter(): ?int;

    /**
     * Set the time-step (counter) of the last accepted TOTP code.
     */
    public function setLastUsedCounter(?int $counter): void;

    /**
     * Get the lockout expiry instant, or null when not locked.
     */
    public function getLockedUntil(): ?\DateTimeImmutable;

    /**
     * Set (or clear with null) the lockout expiry instant.
     */
    public function setLockedUntil(?\DateTimeImmutable $lockedUntil): void;

    /**
     * Check if backup code exists.
     */
    public function hasBackupCode(string $code): bool;

    /**
     * Get all backup codes.
     *
     * @return list<string>|null
     */
    public function getBackupCodes(): ?array;

    /**
     * Set backup codes.
     *
     * @param list<string>|null $backupCodes
     */
    public function setBackupCodes(?array $backupCodes): void;

    /**
     * Remove a backup code.
     */
    public function removeBackupCode(string $code): void;
}
