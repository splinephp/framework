<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security\User;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Security\Exception\AccountExpiredException;
use Spline\Framework\Security\Exception\CredentialsExpiredException;
use Spline\Framework\Security\Exception\DisabledAccountException;
use Spline\Framework\Security\Exception\LockedAccountException;
use Spline\Framework\Security\User\CredentialsExpirableUserInterface;
use Spline\Framework\Security\User\ExpirableUserInterface;
use Spline\Framework\Security\User\LockableUserInterface;
use Spline\Framework\Security\User\SoftDeletableUserInterface;
use Spline\Framework\Security\User\UserChecker;
use Spline\Framework\Security\User\UserInterface;

#[CoversClass(UserChecker::class)]
class UserCheckerTest extends TestCase
{
    public function testCheckPreAuthPassesForEnabledPlainUser(): void
    {
        $checker = new UserChecker();
        $checker->checkPreAuth($this->plainUser(enabled: true));
        $this->addToAssertionCount(1);
    }

    public function testCheckPreAuthThrowsForDisabledUser(): void
    {
        $this->expectException(DisabledAccountException::class);

        (new UserChecker())->checkPreAuth($this->plainUser(enabled: false));
    }

    /**
     * The lock reason is administrator-authored and belongs in the log, not
     * in the exception any handler might render to the visitor.
     */
    public function testCheckPreAuthThrowsForLockedUserWithoutExposingTheReason(): void
    {
        try {
            (new UserChecker())->checkPreAuth($this->lockableUser(locked: true, reason: 'Account compromised'));
            $this->fail('Expected a LockedAccountException.');
        } catch (LockedAccountException $e) {
            $this->assertStringNotContainsString('compromised', $e->getMessage());
            $this->assertMatchesRegularExpression('/locked.*administrator/', $e->getMessage());
        }
    }

    public function testCheckPreAuthLockedUserUsesDefaultMessageWhenReasonNull(): void
    {
        $this->expectException(LockedAccountException::class);
        $this->expectExceptionMessageMatches('/locked.*administrator/');

        (new UserChecker())->checkPreAuth($this->lockableUser(locked: true, reason: null));
    }

    public function testCheckPreAuthPassesForUnlockedLockableUser(): void
    {
        (new UserChecker())->checkPreAuth($this->lockableUser(locked: false));
        $this->addToAssertionCount(1);
    }

    public function testCheckPreAuthThrowsForExpiredAccount(): void
    {
        $this->expectException(AccountExpiredException::class);

        (new UserChecker())->checkPreAuth($this->expirableUser(expired: true));
    }

    public function testCheckPreAuthPassesForNonExpiredAccount(): void
    {
        (new UserChecker())->checkPreAuth($this->expirableUser(expired: false));
        $this->addToAssertionCount(1);
    }

    public function testCheckPreAuthSkipsLockChecksWhenInterfaceNotImplemented(): void
    {
        // A plain UserInterface (no LockableUserInterface) must not trigger lock checks
        // even if it happens to have an isLocked() method via duck typing.
        (new UserChecker())->checkPreAuth($this->plainUser(enabled: true));
        $this->addToAssertionCount(1);
    }

    public function testCheckPostAuthPassesForPlainUser(): void
    {
        (new UserChecker())->checkPostAuth($this->plainUser(enabled: true));
        $this->addToAssertionCount(1);
    }

    public function testCheckPostAuthThrowsForExpiredCredentials(): void
    {
        $this->expectException(CredentialsExpiredException::class);

        (new UserChecker())->checkPostAuth($this->credentialsExpirableUser(expired: true));
    }

    public function testCheckPostAuthPassesForFreshCredentials(): void
    {
        (new UserChecker())->checkPostAuth($this->credentialsExpirableUser(expired: false));
        $this->addToAssertionCount(1);
    }

    public function testDisabledCheckTakesPrecedenceOverLocked(): void
    {
        // Disabled + locked → should throw Disabled (it's checked first).
        $user = new class implements LockableUserInterface {
            public function getId(): int
            {
                return 1;
            }

            public function getEmail(): string
            {
                return 'u@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'u@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return false;
            }

            public function isLocked(): bool
            {
                return true;
            }

            public function getLockedAt(): ?\DateTimeImmutable
            {
                return null;
            }

            public function getLockedReason(): ?string
            {
                return null;
            }
        };

        $this->expectException(DisabledAccountException::class);
        (new UserChecker())->checkPreAuth($user);
    }

    public function testCheckPreAuthThrowsForSoftDeletedUser(): void
    {
        // The message must not reveal the account was deleted.
        $this->expectException(DisabledAccountException::class);
        $this->expectExceptionMessageMatches('/disabled.*administrator/');

        (new UserChecker())->checkPreAuth($this->softDeletableUser(deleted: true));
    }

    public function testCheckPreAuthPassesForNonDeletedSoftDeletableUser(): void
    {
        (new UserChecker())->checkPreAuth($this->softDeletableUser(deleted: false));
        $this->addToAssertionCount(1);
    }

    private function softDeletableUser(bool $deleted): SoftDeletableUserInterface
    {
        return new class($deleted) implements SoftDeletableUserInterface {
            public function __construct(private bool $deleted)
            {
            }

            public function getId(): int
            {
                return 1;
            }

            public function getEmail(): string
            {
                return 'deleted@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'deleted@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function isDeleted(): bool
            {
                return $this->deleted;
            }
        };
    }

    private function plainUser(bool $enabled): UserInterface
    {
        return new class($enabled) implements UserInterface {
            public function __construct(private bool $enabled)
            {
            }

            public function getId(): int
            {
                return 1;
            }

            public function getEmail(): string
            {
                return 'plain@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'plain@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return $this->enabled;
            }
        };
    }

    private function lockableUser(bool $locked, ?string $reason = null): LockableUserInterface
    {
        return new class($locked, $reason) implements LockableUserInterface {
            public function __construct(private bool $locked, private ?string $reason)
            {
            }

            public function getId(): int
            {
                return 2;
            }

            public function getEmail(): string
            {
                return 'lockable@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'lockable@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function isLocked(): bool
            {
                return $this->locked;
            }

            public function getLockedAt(): ?\DateTimeImmutable
            {
                return $this->locked ? new \DateTimeImmutable() : null;
            }

            public function getLockedReason(): ?string
            {
                return $this->reason;
            }
        };
    }

    private function expirableUser(bool $expired): ExpirableUserInterface
    {
        return new class($expired) implements ExpirableUserInterface {
            public function __construct(private bool $expired)
            {
            }

            public function getId(): int
            {
                return 3;
            }

            public function getEmail(): string
            {
                return 'expirable@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'expirable@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function isAccountExpired(): bool
            {
                return $this->expired;
            }

            public function getAccountExpiresAt(): ?\DateTimeImmutable
            {
                return $this->expired ? new \DateTimeImmutable('-1 day') : null;
            }
        };
    }

    private function credentialsExpirableUser(bool $expired): CredentialsExpirableUserInterface
    {
        return new class($expired) implements CredentialsExpirableUserInterface {
            public function __construct(private bool $expired)
            {
            }

            public function getId(): int
            {
                return 4;
            }

            public function getEmail(): string
            {
                return 'creds@example.com';
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function getUserIdentifier(): string
            {
                return 'creds@example.com';
            }

            public function eraseCredentials(): void
            {
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function isCredentialsExpired(): bool
            {
                return $this->expired;
            }

            public function getCredentialsExpireAt(): ?\DateTimeImmutable
            {
                return $this->expired ? new \DateTimeImmutable('-1 day') : null;
            }
        };
    }
}
