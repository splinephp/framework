<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Resolver;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Attributes\CurrentUser;
use Spline\Framework\Resolver\UserResolver;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Token\Storage\TokenStorage;
use Spline\Framework\Security\Token\UsernamePasswordToken;
use Spline\Framework\Security\User\UserInterface;

#[CoversClass(UserResolver::class)]
class UserResolverTest extends TestCase
{
    private UserResolver $resolver;
    private TokenStorage $tokenStorage;

    protected function setUp(): void
    {
        $this->tokenStorage = new TokenStorage();
        $this->resolver = new UserResolver($this->tokenStorage);
    }

    public function testSupportsReturnsTrueForParameterWithCurrentUserAttribute(): void
    {
        // Arrange
        $testClass = new class {
            public function method(#[CurrentUser] mixed $user): void
            {
            }
        };
        $reflection = new \ReflectionMethod($testClass, 'method');
        $parameter = $reflection->getParameters()[0];

        // Act
        $result = $this->resolver->supports($parameter);

        // Assert
        $this->assertTrue($result);
    }

    public function testSupportsReturnsFalseForParameterWithoutCurrentUserAttribute(): void
    {
        // Arrange
        $testClass = new class {
            public function method(mixed $user): void
            {
            }
        };
        $reflection = new \ReflectionMethod($testClass, 'method');
        $parameter = $reflection->getParameters()[0];

        // Act
        $result = $this->resolver->supports($parameter);

        // Assert
        $this->assertFalse($result);
    }

    public function testResolveReturnsUserFromTokenStorage(): void
    {
        // Arrange
        $user = new TestUser();
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);
        $this->tokenStorage->setToken($token);
        $testClass = new class {
            public function method(#[CurrentUser] mixed $user): void
            {
            }
        };
        $reflection = new \ReflectionMethod($testClass, 'method');
        $parameter = $reflection->getParameters()[0];
        $providedParameters = [];

        // Act
        $result = $this->resolver->resolve($parameter, $providedParameters);

        // Assert
        $this->assertInstanceOf(UserInterface::class, $result);
        $this->assertSame($user, $result);
    }

    public function testResolveReturnsNullWhenNoTokenInStorage(): void
    {
        // Arrange
        $this->tokenStorage->setToken(null); // No token
        $testClass = new class {
            public function method(#[CurrentUser] mixed $user): void
            {
            }
        };
        $reflection = new \ReflectionMethod($testClass, 'method');
        $parameter = $reflection->getParameters()[0];
        $providedParameters = [];

        // Act
        $result = $this->resolver->resolve($parameter, $providedParameters);

        // Assert
        $this->assertNull($result);
    }

    public function testResolveIgnoresProvidedParameters(): void
    {
        // Arrange
        $user = new TestUser();
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);
        $this->tokenStorage->setToken($token);
        $testClass = new class {
            public function method(#[CurrentUser] mixed $user): void
            {
            }
        };
        $reflection = new \ReflectionMethod($testClass, 'method');
        $parameter = $reflection->getParameters()[0];
        $providedParameters = ['user' => new TestUser()]; // Different user instance

        // Act
        $result = $this->resolver->resolve($parameter, $providedParameters);

        // Assert
        $this->assertSame($user, $result); // Should return user from token, not providedParameters
    }

    public function testAnonymousRequestWithARequiredUserIsAnAuthenticationFailure(): void
    {
        $testClass = new class {
            public function method(#[CurrentUser] UserInterface $user): void
            {
            }
        };
        $parameter = (new \ReflectionMethod($testClass, 'method'))->getParameters()[0];

        $this->expectException(AuthenticationException::class);
        $this->resolver->resolve($parameter, []);
    }

    public function testAnonymousRequestWithANullableUserResolvesToNull(): void
    {
        $testClass = new class {
            public function method(#[CurrentUser] ?UserInterface $user): void
            {
            }
        };
        $parameter = (new \ReflectionMethod($testClass, 'method'))->getParameters()[0];

        $this->assertNull($this->resolver->resolve($parameter, []));
    }
}

// Simple UserInterface implementation
class TestUser implements UserInterface
{
    public function getId(): mixed
    {
        return 1;
    }

    public function getEmail(): string
    {
        return 'test@example.com';
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getPassword(): ?string
    {
        return null;
    }

    public function getSalt(): ?string
    {
        return null;
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return 'testuser';
    }

    public function isEnabled(): bool
    {
        return true;
    }
}
