<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Csrf;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * CSRF Token Manager.
 *
 * Generates, stores, and validates CSRF tokens to prevent Cross-Site Request Forgery attacks.
 * Tokens are stored in session and validated against submitted values using timing-safe comparison.
 *
 * Based on Symfony Security CSRF component best practices.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class CsrfTokenManager implements CsrfTokenManagerInterface
{
    private const SESSION_KEY = '_csrf_tokens';
    private const TOKEN_LENGTH = 32; // 32 bytes = 64 hex characters

    /**
     * Cap stored token ids per session. Without this, a malicious or buggy
     * caller can grow the session indefinitely by minting tokens with new ids.
     * Eviction is least-recently-used by mint or render, so the ids every
     * page touches (the firewall token, login, logout) survive a page that
     * mints dozens of per-row ids.
     */
    private const MAX_TOKENS_PER_SESSION = 50;

    private string $defaultTokenId;

    public function __construct(
        private SessionInterface $session,
        string $defaultTokenId = 'csrf_token',
    ) {
        $this->defaultTokenId = $defaultTokenId;
    }

    /**
     * Generate a new CSRF token for the given token ID.
     *
     * @param string|null $tokenId Unique identifier for this token (e.g., 'login', 'delete_user')
     */
    public function getToken(?string $tokenId = null): CsrfToken
    {
        $tokenId ??= $this->defaultTokenId;

        // Check if token already exists in session
        $tokens = $this->getSessionTokens();

        if (isset($tokens[$tokenId])) {
            // Move it to the most-recent end so the cap below evicts ids that
            // have not been rendered lately, not the firewall-wide token a
            // page of per-row ids happens to have been minted after.
            $value = $tokens[$tokenId];
            unset($tokens[$tokenId]);
            $tokens[$tokenId] = $value;
            $this->setSessionTokens($tokens);

            return new CsrfToken($tokenId, $value);
        }

        // Generate new token
        $value = $this->generateTokenValue();

        // Evict the least recently minted or rendered ids if we'd exceed
        // the cap; getToken() on an existing id refreshes its position.
        while (count($tokens) >= self::MAX_TOKENS_PER_SESSION) {
            array_shift($tokens);
        }

        // Store in session
        $tokens[$tokenId] = $value;
        $this->setSessionTokens($tokens);

        return new CsrfToken($tokenId, $value);
    }

    /**
     * Refresh the token for the given token ID (generate new value).
     */
    public function refreshToken(?string $tokenId = null): CsrfToken
    {
        $tokenId ??= $this->defaultTokenId;

        // Remove old token
        $this->removeToken($tokenId);

        // Generate new token
        return $this->getToken($tokenId);
    }

    /**
     * Validate a CSRF token.
     *
     * Uses timing-safe comparison to prevent timing attacks.
     *
     * @param CsrfToken $token The token to validate
     *
     * @return bool True if valid, false otherwise
     */
    public function isTokenValid(#[\SensitiveParameter] CsrfToken $token): bool
    {
        $tokens = $this->getSessionTokens();

        // Check if token exists in session
        if (!isset($tokens[$token->getId()])) {
            return false;
        }

        $expectedValue = $tokens[$token->getId()];
        $actualValue = $token->getValue();

        // Timing-safe comparison
        return hash_equals($expectedValue, $actualValue);
    }

    /**
     * Validate a token by ID and value.
     *
     * Convenience method for direct validation without creating CsrfToken object.
     *
     * Callers hand over whatever the request contained, so a missing or empty
     * value is answered with false rather than the InvalidArgumentException
     * CsrfToken raises — an absent token is an invalid submission, not a
     * programming error.
     *
     * @param string      $tokenId    The token identifier
     * @param string|null $tokenValue The token value to validate
     *
     * @return bool True if valid, false otherwise
     */
    public function validateToken(string $tokenId, ?string $tokenValue): bool
    {
        if (null === $tokenValue || '' === $tokenValue) {
            return false;
        }

        return $this->isTokenValid(new CsrfToken($tokenId, $tokenValue));
    }

    /**
     * Remove a token from storage.
     */
    public function removeToken(?string $tokenId = null): void
    {
        $tokenId ??= $this->defaultTokenId;

        $tokens = $this->getSessionTokens();
        unset($tokens[$tokenId]);
        $this->setSessionTokens($tokens);
    }

    /**
     * Check if a token exists in storage.
     */
    public function hasToken(?string $tokenId = null): bool
    {
        $tokenId ??= $this->defaultTokenId;
        $tokens = $this->getSessionTokens();

        return isset($tokens[$tokenId]);
    }

    /**
     * Get all stored token IDs.
     *
     * @return array<string>
     */
    public function getTokenIds(): array
    {
        $tokens = $this->getSessionTokens();

        return array_keys($tokens);
    }

    /**
     * Clear all CSRF tokens from storage.
     */
    public function clear(): void
    {
        $this->setSessionTokens([]);
    }

    /**
     * Generate a cryptographically secure random token value.
     *
     * @return string Hex-encoded random bytes
     */
    private function generateTokenValue(): string
    {
        return bin2hex(random_bytes(self::TOKEN_LENGTH));
    }

    /**
     * Get all tokens from session.
     *
     * @return array<string, string>
     */
    private function getSessionTokens(): array
    {
        return $this->session->get(self::SESSION_KEY, []);
    }

    /**
     * Store tokens in session.
     *
     * @param array<string, string> $tokens
     */
    private function setSessionTokens(array $tokens): void
    {
        $this->session->set(self::SESSION_KEY, $tokens);
    }
}
