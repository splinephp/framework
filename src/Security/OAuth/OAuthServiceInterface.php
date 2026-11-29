<?php

declare(strict_types=1);

namespace Spline\Framework\Security\OAuth;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\User\UserInterface;

/**
 * Interface for OAuth 2.1 Service.
 *
 * Defines the contract for OAuth token lifecycle management:
 * creation, validation, refresh (with rotation), revocation, and cleanup.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface OAuthServiceInterface
{
    /**
     * Create an access token with optional refresh token.
     *
     * @param list<string> $scopes
     */
    public function createAccessToken(
        UserInterface $user,
        string $clientId,
        string $grantType,
        array $scopes = [],
        ?ServerRequestInterface $request = null,
        bool $includeRefreshToken = true,
    ): OAuthAccessTokenInterface;

    /**
     * Validate an access token string and return the token entity,
     * or null if the token is invalid / expired / revoked.
     */
    public function validateAccessToken(#[\SensitiveParameter] string $accessToken): ?OAuthAccessTokenInterface;

    /**
     * Refresh an access token using a refresh token.
     * Implements refresh-token rotation (OAuth 2.1 requirement).
     */
    public function refreshAccessToken(
        #[\SensitiveParameter] string $refreshToken,
        string $clientId,
        ?ServerRequestInterface $request = null,
    ): ?OAuthAccessTokenInterface;

    /**
     * Revoke an access token.
     *
     * @return bool true if the token was found and revoked
     */
    public function revokeAccessToken(#[\SensitiveParameter] string $accessToken): bool;

    /**
     * Revoke all tokens for a user.
     */
    public function revokeAllUserTokens(UserInterface $user): void;

    /**
     * Format a token entity into an OAuth 2.1 token response array.
     *
     * @return array<string, mixed>
     */
    public function formatTokenResponse(#[\SensitiveParameter] OAuthAccessTokenInterface $token): array;

    /**
     * Clean up expired tokens (maintenance).
     *
     * @return int Number of deleted tokens
     */
    public function cleanupExpiredTokens(): int;
}
