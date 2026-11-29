<?php

namespace Spline\Framework\Tests\Unit\Security\Authenticator;

use Spline\Framework\Security\Authenticator\ApiKeyAuthenticator;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Token\ApiKeyToken;
use Spline\Framework\Security\User\InMemoryUser;
use Spline\Framework\Tests\App\InMemoryUserProvider;
use Spline\Framework\Tests\Case\AppTestCase;
use Spline\Http\ServerRequest;
use Spline\Http\Uri;

class ApiKeyAuthenticatorTest extends AppTestCase
{
    private InMemoryUserProvider $userProvider;
    /** @var array<string, mixed> */
    private array $apiKeys = [
        'valid-api-key-123' => 'user1@example.com',
        'another-valid-key' => 'user2@example.com',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->userProvider = new InMemoryUserProvider();
        $this->userProvider->addUser(new InMemoryUser('user1@example.com', 'password', ['ROLE_USER']));
        $this->userProvider->addUser(new InMemoryUser('user2@example.com', 'password', ['ROLE_ADMIN']));
    }

    public function testConstructorThrowsExceptionWhenApiKeysAreEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('API keys must be configured.');

        new ApiKeyAuthenticator($this->userProvider, ['api_keys' => []]);
    }

    public function testConstructorThrowsExceptionWhenApiKeysAreMissing(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('API keys must be configured.');

        new ApiKeyAuthenticator($this->userProvider, []);
    }

    public function testConstructorSetsDefaultOptions(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $this->assertInstanceOf(ApiKeyAuthenticator::class, $authenticator);
    }

    public function testSupportsReturnsTrueWhenApiKeyHeaderExists(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => 'valid-api-key-123']
        );

        $this->assertTrue($authenticator->supports($request));
    }

    public function testSupportsReturnsFalseWhenApiKeyHeaderIsMissing(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: []
        );

        $this->assertFalse($authenticator->supports($request));
    }

    public function testSupportsReturnsTrueWhenApiKeyInQueryParameter(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
            'query_parameter' => 'api_key',
        ]);

        $request = (new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test?api_key=valid-api-key-123'),
            headers: []
        ))->withQueryParams(['api_key' => 'valid-api-key-123']);

        $this->assertTrue($authenticator->supports($request));
    }

    public function testSupportsReturnsFalseWhenQueryParameterNotConfigured(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = (new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test?api_key=valid-api-key-123'),
            headers: []
        ))->withQueryParams(['api_key' => 'valid-api-key-123']);

        $this->assertFalse($authenticator->supports($request));
    }

    public function testSupportsWorksWithCustomHeaderName(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
            'header_name' => 'X-Custom-API-Key',
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-Custom-API-Key' => 'valid-api-key-123']
        );

        $this->assertTrue($authenticator->supports($request));
    }

    public function testAuthenticateThrowsExceptionWhenApiKeyIsMissing(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: []
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Missing API key.');

        $authenticator->authenticate($request);
    }

    public function testAuthenticateThrowsExceptionWhenApiKeyIsEmpty(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => '']
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Missing API key.');

        $authenticator->authenticate($request);
    }

    public function testAuthenticateThrowsExceptionWhenApiKeyIsInvalid(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => 'invalid-key']
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid API key.');

        $authenticator->authenticate($request);
    }

    public function testAuthenticateThrowsExceptionWhenUserNotFound(): void
    {
        // Use keys that map to a user NOT in the provider
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => ['orphan-key' => 'nobody@example.com'],
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => 'orphan-key']
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('User not found for API key.');

        $authenticator->authenticate($request);
    }

    public function testAuthenticateSuccessfullyWithHeader(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => 'valid-api-key-123']
        );

        $result = $authenticator->authenticate($request);

        $this->assertSame('user1@example.com', $result->getUserIdentifier());
    }

    public function testAuthenticateSuccessfullyWithQueryParameter(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
            'query_parameter' => 'api_key',
        ]);

        $request = (new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test?api_key=another-valid-key'),
            headers: []
        ))->withQueryParams(['api_key' => 'another-valid-key']);

        $result = $authenticator->authenticate($request);

        $this->assertSame('user2@example.com', $result->getUserIdentifier());
    }

    public function testAuthenticatePrefersHeaderOverQueryParameter(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
            'query_parameter' => 'api_key',
        ]);

        $request = (new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test?api_key=another-valid-key'),
            headers: ['X-API-KEY' => 'valid-api-key-123']
        ))->withQueryParams(['api_key' => 'another-valid-key']);

        $result = $authenticator->authenticate($request);

        // Should use header key (user1) over query parameter (user2)
        $this->assertSame('user1@example.com', $result->getUserIdentifier());
    }

    public function testAuthenticateTrimsApiKey(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test'),
            headers: ['X-API-KEY' => '  valid-api-key-123  ']
        );

        $result = $authenticator->authenticate($request);

        $this->assertSame('user1@example.com', $result->getUserIdentifier());
    }

    public function testCreateTokenReturnsApiKeyToken(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $user = new InMemoryUser('user1@example.com', 'password', ['ROLE_USER']);
        $token = $authenticator->createToken($user, 'main');

        $this->assertInstanceOf(ApiKeyToken::class, $token);
        $this->assertSame('user1@example.com', $token->getUser()?->getUserIdentifier());
        $this->assertEquals('main', $token->getFirewallName());
        $this->assertEquals(['ROLE_USER'], $token->getRoles());
    }

    public function testUnauthorizedResponseReturns401WithWWWAuthenticate(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test')
        );

        $exception = new AuthenticationException('Invalid API key');
        $response = $authenticator->unauthorizedResponse($request, $exception);

        $this->assertEquals(401, $response->getStatusCode());
        $this->assertTrue($response->hasHeader('WWW-Authenticate'));
        $this->assertStringContainsString('X-API-KEY', $response->getHeaderLine('WWW-Authenticate'));

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals('invalid_api_key', $body['error']);
    }

    public function testUnauthorizedResponseUsesCustomHeaderName(): void
    {
        $authenticator = new ApiKeyAuthenticator($this->userProvider, [
            'api_keys' => $this->apiKeys,
            'header_name' => 'X-Custom-Key',
        ]);

        $request = new ServerRequest(
            method: 'GET',
            uri: new Uri('/api/test')
        );

        $exception = new AuthenticationException('Invalid API key');
        $response = $authenticator->unauthorizedResponse($request, $exception);

        $this->assertTrue($response->hasHeader('WWW-Authenticate'));
        $this->assertStringContainsString('X-Custom-Key', $response->getHeaderLine('WWW-Authenticate'));
    }
}
