<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security\User;

use Spline\Framework\Security\Exception\UnsupportedUserException;
use Spline\Framework\Security\Exception\UserNotFoundException;
use Spline\Framework\Security\User\EntityUserProvider;
use Spline\Framework\Security\User\InMemoryUser;
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Tests\App\Entity\User;
use Spline\Framework\Tests\Case\AppTestCase;

class EntityUserProviderTest extends AppTestCase
{
    private EntityUserProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refreshDatabase();
        $this->loadFixtures();

        $this->provider = new EntityUserProvider(
            $this->app()->entityManager(),
            User::class,
            'email',
        );
    }

    public function testLoadUserByIdentifierReturnsUser(): void
    {
        $user = $this->provider->loadUserByIdentifier('johndoe@example.com');

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('johndoe@example.com', $user->getEmail());
    }

    public function testLoadUserByIdentifierThrowsWhenMissing(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->provider->loadUserByIdentifier('nobody@example.com');
    }

    public function testLoadUserByIdentifierRefusesSoftDeletedUser(): void
    {
        $user = $this->provider->loadUserByIdentifier('johndoe@example.com');
        assert($user instanceof User);
        $user->softDelete();
        $this->app()->entityManager()->flush();

        $this->expectException(UserNotFoundException::class);
        $this->provider->loadUserByIdentifier('johndoe@example.com');
    }

    public function testRefreshUserRefusesSoftDeletedUser(): void
    {
        // Deleting a logged-in user must kill their session on the next
        // request — the refresh is where that enforcement lives.
        $user = $this->provider->loadUserByIdentifier('johndoe@example.com');
        assert($user instanceof User);
        $user->softDelete();
        $this->app()->entityManager()->flush();

        $this->expectException(UserNotFoundException::class);
        $this->provider->refreshUser($user);
    }

    public function testRefreshUserReloadsFromDatabase(): void
    {
        $user = $this->provider->loadUserByIdentifier('johndoe@example.com');

        $refreshed = $this->provider->refreshUser($user);

        $this->assertInstanceOf(User::class, $refreshed);
        $this->assertSame($user->getId(), $refreshed->getId());
    }

    public function testRefreshUserThrowsForUnsupportedClass(): void
    {
        // A user that is not the configured entity class.
        $this->expectException(UnsupportedUserException::class);
        $this->provider->refreshUser(new InMemoryUser('someone@example.com', 'hash', ['ROLE_USER']));
    }

    public function testSupportsClass(): void
    {
        $this->assertTrue($this->provider->supportsClass(User::class));
        $this->assertFalse($this->provider->supportsClass(\stdClass::class));
    }

    public function testUpgradePasswordPersistsNewHash(): void
    {
        $user = $this->provider->loadUserByIdentifier('johndoe@example.com');
        self::assertInstanceOf(PasswordAuthenticatedUserInterface::class, $user);
        $newHash = password_hash('rotated-secret', PASSWORD_BCRYPT);

        $this->provider->upgradePassword($user, $newHash);

        // Clear the identity map and reload to prove it persisted to the database.
        $this->app()->entityManager()->clear();
        $reloaded = $this->provider->loadUserByIdentifier('johndoe@example.com');

        self::assertInstanceOf(User::class, $reloaded);
        $this->assertSame($newHash, $reloaded->getPassword());
    }
}
