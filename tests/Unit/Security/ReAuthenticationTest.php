<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security;

use Psr\Clock\ClockInterface;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\Security\AuthenticationMethod;
use Spline\Framework\Security\AuthenticationTrustResolverInterface;
use Spline\Framework\Security\ReAuthentication;
use Spline\Framework\Tests\Case\AppTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * IS_AUTHENTICATED_VERY_RECENTLY on a route: a fresh login passes, a stale
 * one is sent to log in again — still signed in, with the page saved to come
 * back to — and logging in again over the live session passes once more.
 */
final class ReAuthenticationTest extends AppTestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refreshDatabase();
        $this->loadFixtures();

        $this->clock = new MockClock();
        $services = new ServiceConfigurator();
        $services->set(ClockInterface::class, fn (): ClockInterface => $this->clock);
        $this->app()->configureServices($services);

        $this->app()->configureFirewall([
            'firewalls' => [
                'main' => [
                    'pattern' => '/',
                    'authenticators' => ['form_login'],
                    'entry_point' => '/login',
                    'logout' => ['path' => '/logout', 'target' => '/login'],
                ],
            ],
        ]);
    }

    public function testALoginRecordsWhenThePasswordWasProven(): void
    {
        $this->login();

        $this->assertSame(
            [AuthenticationMethod::PASSWORD => $this->clock->now()->getTimestamp()],
            $this->app()->tokenStorage()->getToken()?->getAuthenticationProofs(),
        );
    }

    public function testAFreshLoginPasses(): void
    {
        $this->login();

        $this->get('/admin/sensitive')->assertStatus(200);
    }

    public function testAStaleLoginIsSentToLogInAgain(): void
    {
        $this->login();
        $this->clock->sleep(301);

        $response = $this->get('/admin/sensitive?tab=keys')->getResponse();

        $this->assertSame(302, $response->getStatusCode(), substr((string) $response->getBody(), 0, 1500));
        $this->assertStringEndsWith('/login', $response->getHeaderLine('Location'));

        $session = $this->app()->session();
        $this->assertSame(
            AuthenticationTrustResolverInterface::IS_AUTHENTICATED_VERY_RECENTLY,
            ReAuthentication::pendingAttribute($session, 'main'),
        );
        $this->assertSame('/admin/sensitive?tab=keys', $session->get(ReAuthentication::targetPathKey('main')));

        // Still signed in: only the page that needs a fresh login is refused.
        $this->get('/admin/dashboard')->assertStatus(200);
    }

    public function testLoggingInAgainOverTheLiveSessionPassesAgain(): void
    {
        $this->login();
        $this->clock->sleep(301);
        $this->get('/admin/sensitive');

        $this->login();

        $this->assertFalse(ReAuthentication::isPending($this->app()->session(), 'main'));
        $this->get('/admin/sensitive')->assertStatus(200);
    }

    public function testTheRecentWindowIsConfigurable(): void
    {
        $this->app()->configureFirewall([
            'firewalls' => [
                'main' => [
                    'pattern' => '/',
                    'authenticators' => ['form_login'],
                    'entry_point' => '/login',
                ],
            ],
            'very_recent_authentication_lifetime' => 60,
        ]);

        $this->login();
        $this->clock->sleep(61);

        $this->get('/admin/sensitive')->assertStatus(302);
    }
}
