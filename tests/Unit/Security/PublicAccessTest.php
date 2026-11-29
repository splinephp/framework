<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security;

use Spline\Framework\Security\SecurityConfigurator;
use Spline\Framework\Tests\Case\AppTestCase;

/**
 * PUBLIC_ACCESS: a path declared public with publicPath() is served anonymously
 * inside its firewall — only the entry-point redirect is waived. The rule is
 * skipped by enforceAccessControl(), so it neither grants nor restricts
 * anything; other rules still apply.
 */
class PublicAccessTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->refreshDatabase();
        $this->loadFixtures();
    }

    /**
     * @param list<string> $publicMethods
     */
    private function configureSecurity(?array $publicMethods = null): void
    {
        $security = new SecurityConfigurator();
        $security->firewall('main', [
            'pattern' => '/',
            'authenticators' => ['form_login'],
            'entry_point' => '/login',
            'logout' => ['path' => '/logout', 'target' => '/login'],
        ]);
        $security->publicPath('/public', $publicMethods);
        $security->accessControl('/profile', ['ROLE_ADMIN']);

        $this->app()->configureSecurity($security);
    }

    public function testPublicPathIsReachableAnonymouslyInsideTheFirewall(): void
    {
        $this->configureSecurity();

        // The same firewall still bounces everything else to the entry point.
        $this->get('/')->assertRedirect('/login');
        $this->get('/public')->assertStatus(200);
    }

    public function testPublicPathShorthandProducesAPublicAccessRule(): void
    {
        $security = new SecurityConfigurator();
        $security->publicPath('/public', ['GET']);

        $this->assertSame([
            ['path' => '/public', 'roles' => [SecurityConfigurator::PUBLIC_ACCESS], 'methods' => ['GET']],
        ], $security->getAccessControlRules());
    }

    public function testMethodRestrictedExemptionOnlyCoversThoseMethods(): void
    {
        $this->configureSecurity(['GET']);

        // Readable anonymously ...
        $this->get('/public')->assertStatus(200);

        // ... but writing still requires a login.
        $this->post('/public', ['x' => 'y'])->assertRedirect('/login');
    }

    public function testAnonymousStateChangeOnPublicPathRequiresCsrfToken(): void
    {
        $this->configureSecurity();

        // Start an anonymous session (the visitor loaded the form page), then
        // forge a POST without a token — the anonymous session cookie is just
        // as ambient as an authenticated one, so the kernel rejects it.
        $this->get('/public')->assertStatus(200);
        $this->app()->session()->set('_seen', true);
        $this->app()->session()->save();

        $response = $this->withoutCsrfToken()->post('/public', ['x' => 'y']);
        $this->assertSame(403, $response->getResponse()->getStatusCode());
    }

    public function testAnonymousStateChangeOnPublicPathSucceedsWithCsrfToken(): void
    {
        $this->configureSecurity();

        $this->get('/public')->assertStatus(200);
        $token = $this->app()->csrfTokenManager()->getToken('csrf')->getValue();
        $this->app()->session()->save();

        $this->post('/public', ['x' => 'y', '_csrf_token' => $token], [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ])->assertStatus(200);
    }

    public function testPublicAccessRuleDoesNotRestrictAnAuthenticatedUser(): void
    {
        $this->configureSecurity();
        $this->login();

        // The PUBLIC_ACCESS rule is skipped by enforceAccessControl(): it must
        // not be treated as a required role the user does not have.
        $this->get('/public')->assertStatus(200);
    }

    public function testFirewallScopedPublicPathDoesNotLeakIntoOtherFirewalls(): void
    {
        $security = new SecurityConfigurator();
        // Declared first so its more specific pattern wins for /profile.
        $security->firewall('admin', [
            'pattern' => '/profile',
            'authenticators' => ['form_login'],
            'entry_point' => '/login',
        ]);
        $security->firewall('site', [
            'pattern' => '/',
            'authenticators' => ['form_login'],
            'entry_point' => '/login',
            'logout' => ['path' => '/logout', 'target' => '/login'],
        ]);
        // '/' prefix-matches every path; the firewall scope keeps the
        // exemption from waiving the login redirect in the admin firewall.
        $security->publicPath('/', null, ['firewall' => 'site']);

        $this->app()->configureSecurity($security);

        // Anonymous access works inside the scoped firewall ...
        $this->get('/')->assertStatus(200);
        $this->get('/public')->assertStatus(200);

        // ... but requests handled by the other firewall still redirect.
        $this->get('/profile')->assertRedirect('/login');
    }

    public function testUnscopedPublicPathStillAppliesInEveryFirewall(): void
    {
        $security = new SecurityConfigurator();
        $security->firewall('admin', [
            'pattern' => '/public',
            'authenticators' => ['form_login'],
            'entry_point' => '/login',
        ]);
        $security->firewall('site', [
            'pattern' => '/',
            'authenticators' => ['form_login'],
            'entry_point' => '/login',
            'logout' => ['path' => '/logout', 'target' => '/login'],
        ]);
        // No firewall option: pre-existing behavior is unchanged.
        $security->publicPath('/public');

        $this->app()->configureSecurity($security);

        $this->get('/public')->assertStatus(200);
    }

    public function testOtherAccessControlRulesStillApply(): void
    {
        $this->configureSecurity();
        $this->login();

        // johndoe is ROLE_USER; /profile requires ROLE_ADMIN.
        $this->get('/profile')->assertStatus(403);
    }
}
