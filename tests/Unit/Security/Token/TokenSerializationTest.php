<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security\Token;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Security\Token\ApiKeyToken;
use Spline\Framework\Security\Token\JwtToken;
use Spline\Framework\Security\Token\OAuthToken;
use Spline\Framework\Security\Token\RememberMeToken;
use Spline\Framework\Security\Token\SwitchUserToken;
use Spline\Framework\Security\Token\TwoFactorToken;
use Spline\Framework\Security\Token\UsernamePasswordToken;
use Spline\Framework\Security\TokenUnserializer;
use Spline\Framework\Security\User\InMemoryUser;

/**
 * Serialization round-trips for every token type, plus fixture-pinned
 * payloads (Fixtures/*-token.txt) that freeze the CURRENT wire format.
 *
 * The fixture tests are the contract that sessions written by an older
 * release keep working after an upgrade: if a token's __serialize shape
 * changes, these fail — that is the signal that __unserialize must stay
 * able to read the old shape (and a new fixture should be added, never
 * a replaced one).
 */
class TokenSerializationTest extends TestCase
{
    private const FIXTURES = __DIR__.'/Fixtures';

    private function user(): InMemoryUser
    {
        return new InMemoryUser('john@example.com', 'secret', ['ROLE_USER']);
    }

    public function testUsernamePasswordTokenRoundTrip(): void
    {
        $token = new UsernamePasswordToken($this->user(), 'main', ['ROLE_USER']);

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(UsernamePasswordToken::class, $restored);
        $this->assertSame('main', $restored->getFirewallName());
        $this->assertSame(['ROLE_USER'], $restored->getRoleNames());
        $this->assertSame('john@example.com', $restored->getUserIdentifier());
    }

    public function testRememberMeTokenRoundTrip(): void
    {
        $token = new RememberMeToken($this->user(), 'main', 's3cr3t');

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(RememberMeToken::class, $restored);
        $this->assertSame('main', $restored->getFirewallName());
        $this->assertSame('john@example.com', $restored->getUserIdentifier());
    }

    /**
     * The remember-me secret is the application-wide signing key. Persisting it
     * would leave a copy at rest in every session record, so one read of the
     * session store would yield cookie-forging capability for every user.
     */
    public function testRememberMeTokenDoesNotPersistTheSecret(): void
    {
        $token = new RememberMeToken($this->user(), 'main', 'super-secret-signing-key');

        $serialized = serialize($token);

        $this->assertStringNotContainsString('super-secret-signing-key', $serialized);

        $restored = unserialize($serialized);

        $this->assertInstanceOf(RememberMeToken::class, $restored);
        $this->assertSame('', $restored->getSecret(), 'A restored token carries no secret');
    }

    public function testApiKeyTokenRoundTrip(): void
    {
        $token = new ApiKeyToken($this->user(), 'main', 'key-123', ['ROLE_API_USER']);

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(ApiKeyToken::class, $restored);
        $this->assertSame('main', $restored->getFirewallName());
        $this->assertSame(['ROLE_API_USER'], $restored->getRoleNames());
    }

    /**
     * The key is the credential; it must not sit in clear in the session store.
     */
    public function testApiKeyTokenDoesNotPersistTheKey(): void
    {
        $token = new ApiKeyToken($this->user(), 'main', 'key-123', ['ROLE_API_USER']);

        $serialized = serialize($token);
        $restored = unserialize($serialized);

        $this->assertStringNotContainsString('key-123', $serialized);
        $this->assertInstanceOf(ApiKeyToken::class, $restored);
        $this->assertNull($restored->getApiKey());
    }

    /**
     * OAuthToken is in the unserialize allowlist, so a session-backed OAuth
     * firewall restores it: its scopes and firewall name must survive.
     */
    public function testOAuthTokenRoundTrip(): void
    {
        $token = new OAuthToken($this->user(), 'api', ['read', 'write'], ['ROLE_USER']);

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(OAuthToken::class, $restored);
        $this->assertSame('api', $restored->getFirewallName());
        $this->assertSame(['read', 'write'], $restored->getScopes());
        $this->assertTrue($restored->hasScope('write'));
        $this->assertSame('john@example.com', $restored->getUserIdentifier());
    }

    public function testJwtTokenRoundTrip(): void
    {
        $token = new JwtToken($this->user(), 'main', ['sub' => 'john@example.com'], ['ROLE_USER']);

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(JwtToken::class, $restored);
        $this->assertSame('main', $restored->getFirewallName());
    }

    public function testTwoFactorTokenRoundTrip(): void
    {
        $token = new TwoFactorToken($this->user(), 'main');

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(TwoFactorToken::class, $restored);
        $this->assertSame('main', $restored->getFirewallName());
    }

    public function testSwitchUserTokenRoundTrip(): void
    {
        $original = new UsernamePasswordToken($this->user(), 'main', ['ROLE_USER']);
        $target = new InMemoryUser('target@example.com', 'x', ['ROLE_USER']);
        $token = new SwitchUserToken($target, 'main', ['ROLE_USER'], $original);

        $restored = unserialize(serialize($token));

        $this->assertInstanceOf(SwitchUserToken::class, $restored);
        $this->assertSame('target@example.com', $restored->getUserIdentifier());
        $this->assertSame('john@example.com', $restored->getOriginalToken()->getUserIdentifier());
    }

    /**
     * @return iterable<string, array{string, class-string, string}>
     */
    public static function provideFixtures(): iterable
    {
        yield 'username_password' => ['username_password-token.txt', UsernamePasswordToken::class, 'john@example.com'];
        yield 'remember_me' => ['remember_me-token.txt', RememberMeToken::class, 'john@example.com'];
        yield 'api_key' => ['api_key-token.txt', ApiKeyToken::class, 'john@example.com'];
        yield 'jwt' => ['jwt-token.txt', JwtToken::class, 'john@example.com'];
        yield 'two_factor' => ['two_factor-token.txt', TwoFactorToken::class, 'john@example.com'];
        yield 'switch_user' => ['switch_user-token.txt', SwitchUserToken::class, 'target@example.com'];
    }

    /**
     * @param class-string $expectedClass
     */
    #[DataProvider('provideFixtures')]
    public function testStoredFixtureStillUnserializes(string $fixture, string $expectedClass, string $identifier): void
    {
        $payload = file_get_contents(self::FIXTURES.'/'.$fixture);
        $this->assertNotFalse($payload, 'Missing fixture '.$fixture);

        // through the hardened TokenUnserializer, exactly like session restore
        $token = TokenUnserializer::create($payload);

        $this->assertInstanceOf($expectedClass, $token);
        $this->assertSame($identifier, $token->getUserIdentifier());
        $this->assertTrue(method_exists($token, 'getFirewallName'));
        $this->assertSame('main', $token->getFirewallName());
    }

    public function testTokenUnserializerRejectsUnlistedClasses(): void
    {
        // \DateTime is autoloadable but not on the allow-list; it comes back
        // as __PHP_Incomplete_Class and is rejected, never handed to callers.
        $this->expectException(\UnexpectedValueException::class);

        TokenUnserializer::create(serialize(new \DateTime()));
    }
}
