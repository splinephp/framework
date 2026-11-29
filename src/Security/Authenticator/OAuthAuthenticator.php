<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\OAuth\OAuthServiceInterface;
use Spline\Framework\Security\Token\OAuthToken;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\User\UserInterface;
use Spline\Http\Response;

/**
 * OAuth 2.1 Authenticator.
 *
 * Authenticates requests using OAuth 2.1 Bearer tokens validated against the
 * configured OAuth service.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class OAuthAuthenticator extends AbstractAuthenticator
{
    /** @var array<string, mixed> */
    private array $options;
    private LoggerInterface $logger;

    /** @var list<string> */
    private array $lastScopes = [];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private OAuthServiceInterface $oauthService,
        array $options = [],
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->options = array_merge([
            'header_name' => 'Authorization',
            'token_prefix' => 'Bearer',
        ], $options);
    }

    public function supports(ServerRequestInterface $request): bool
    {
        $authHeader = $request->getHeaderLine($this->options['header_name']);

        return str_starts_with($authHeader, $this->options['token_prefix'].' ');
    }

    /**
     * @throws AuthenticationException
     */
    public function authenticate(ServerRequestInterface $request): UserInterface
    {
        $clientIp = $request->getServerParams()['REMOTE_ADDR'] ?? 'unknown';

        try {
            $accessToken = $this->extractToken($request);

            $tokenEntity = $this->oauthService->validateAccessToken($accessToken);

            if (null === $tokenEntity) {
                $this->logger->warning('OAuth authentication failed: Invalid or expired token', [
                    'ip' => $clientIp,
                ]);
                throw new AuthenticationException('Invalid or expired access token.');
            }

            $user = $tokenEntity->getUser();
            $scopes = $tokenEntity->getScopes();

            $this->logger->info('Successful OAuth authentication', [
                'username' => $user->getUserIdentifier(),
                'ip' => $clientIp,
                'client_id' => $tokenEntity->getClientId(),
                'scopes' => $scopes,
            ]);

            $this->lastScopes = $scopes;

            return $user;
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('OAuth authentication error: '.$e->getMessage(), [
                'ip' => $clientIp,
                'exception' => get_class($e),
            ]);
            // Detail of the underlying error stays in the log; the client
            // gets a generic message.
            throw new AuthenticationException('Authentication failed.', 0, $e);
        }
    }

    public function createToken(UserInterface $user, string $firewallName): TokenInterface
    {
        return new OAuthToken($user, $firewallName, $this->lastScopes, $user->getRoles());
    }

    /**
     * Generic 401 per RFC 6750. Detail stays in the log; clients only learn
     * "invalid_token" — not whether the token was expired, malformed, or
     * unknown to the introspection endpoint.
     *
     * @throws \JsonException
     */
    public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface
    {
        $challenge = sprintf(
            '%s realm="Access to the API", error="invalid_token"',
            $this->options['token_prefix'],
        );

        return Response::json([
            'error' => 'invalid_token',
            'error_description' => 'Authentication required.',
        ], 401)
            ->withHeader('WWW-Authenticate', $challenge);
    }

    /**
     * @throws AuthenticationException
     */
    private function extractToken(ServerRequestInterface $request): string
    {
        $authHeader = $request->getHeaderLine($this->options['header_name']);
        $prefix = $this->options['token_prefix'].' ';

        if (!str_starts_with($authHeader, $prefix)) {
            throw new AuthenticationException('Missing or invalid Authorization header.');
        }

        $token = trim(substr($authHeader, strlen($prefix)));

        if ('' === $token) {
            throw new AuthenticationException('Access token is empty.');
        }

        return $token;
    }
}
