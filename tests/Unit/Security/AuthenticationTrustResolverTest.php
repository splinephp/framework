<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Security\AuthenticationTrustResolver;
use Spline\Framework\Security\Token\RememberMeToken;
use Spline\Framework\Security\Token\UsernamePasswordToken;
use Spline\Framework\Security\User\InMemoryUser;

#[CoversClass(AuthenticationTrustResolver::class)]
class AuthenticationTrustResolverTest extends TestCase
{
    private AuthenticationTrustResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new AuthenticationTrustResolver();
    }

    private function usernamePasswordToken(): UsernamePasswordToken
    {
        return new UsernamePasswordToken(
            new InMemoryUser('john@example.com', 'secret', ['ROLE_USER']),
            'main',
            ['ROLE_USER']
        );
    }

    private function rememberMeToken(): RememberMeToken
    {
        return new RememberMeToken(
            new InMemoryUser('john@example.com', 'secret', ['ROLE_USER']),
            'main',
            's3cr3t'
        );
    }

    public function testIsAuthenticated(): void
    {
        $this->assertFalse($this->resolver->isAuthenticated(null));
        $this->assertFalse($this->resolver->isAuthenticated());
        $this->assertTrue($this->resolver->isAuthenticated($this->usernamePasswordToken()));
        $this->assertTrue($this->resolver->isAuthenticated($this->rememberMeToken()));
    }

    public function testIsRememberMe(): void
    {
        $this->assertFalse($this->resolver->isRememberMe(null));
        $this->assertFalse($this->resolver->isRememberMe($this->usernamePasswordToken()));
        $this->assertTrue($this->resolver->isRememberMe($this->rememberMeToken()));
    }

    public function testIsFullFledged(): void
    {
        $this->assertFalse($this->resolver->isFullFledged(null));
        $this->assertTrue($this->resolver->isFullFledged($this->usernamePasswordToken()));

        // remember-me sessions are authenticated but not full-fledged
        $this->assertFalse($this->resolver->isFullFledged($this->rememberMeToken()));
    }

    public function testRecentAuthenticationFollowsTheLatestProof(): void
    {
        $clock = new \Symfony\Component\Clock\MockClock('2026-11-30 12:00:00');
        $resolver = new AuthenticationTrustResolver(7_200, 300, $clock);
        $token = $this->usernamePasswordToken();
        $token->setAuthenticationProofs(['pwd' => $clock->now()->getTimestamp()]);

        $this->assertTrue($resolver->isAuthenticatedVeryRecently($token));
        $this->assertTrue($resolver->isAuthenticatedRecently($token));

        $clock->sleep(301);
        $this->assertFalse($resolver->isAuthenticatedVeryRecently($token));
        $this->assertTrue($resolver->isAuthenticatedRecently($token));

        $clock->sleep(7_200);
        $this->assertFalse($resolver->isAuthenticatedRecently($token));
        $this->assertFalse($resolver->grants('IS_AUTHENTICATED_RECENTLY', $token));
    }

    public function testATokenWithoutProofsOrFromRememberMeIsNeverRecent(): void
    {
        $this->assertFalse($this->resolver->isAuthenticatedRecently($this->usernamePasswordToken()));

        $remembered = $this->rememberMeToken();
        $remembered->setAuthenticationProofs(['pwd' => time()]);
        $this->assertFalse($this->resolver->isAuthenticatedRecently($remembered));
    }

    public function testProofsSurviveTheSessionAndForgedOnesAreDropped(): void
    {
        $token = $this->usernamePasswordToken();
        $token->setAuthenticationProofs(['pwd' => 100, 'otp' => 200]);

        $restored = unserialize(serialize($token));
        $this->assertInstanceOf(UsernamePasswordToken::class, $restored);
        $this->assertSame(['pwd' => 100, 'otp' => 200], $restored->getAuthenticationProofs());

        // A session payload carrying anything but method => timestamp keeps only the valid entries.
        $data = $token->__serialize();
        $data[2][5] = ['pwd' => 100, 'bad' => 'x', 3 => 4];
        $forged = $this->usernamePasswordToken();
        $forged->__unserialize($data);
        $this->assertSame(['pwd' => 100], $forged->getAuthenticationProofs());
    }
}
