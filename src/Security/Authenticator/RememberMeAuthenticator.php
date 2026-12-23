<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Exception\CookieTheftException;
use Spline\Framework\Security\Exception\UserNotFoundException;
use Spline\Framework\Security\RememberMe\PersistentToken;
use Spline\Framework\Security\RememberMe\RememberMeTokenProviderInterface;
use Spline\Framework\Security\Token\RememberMeToken;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Security\User\UserInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Http\Response;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class RememberMeAuthenticator extends AbstractAuthenticator implements AmbientCredentialInterface
{
    /**
     * How long the value a rotation replaced stays acceptable, in seconds.
     *
     * Rotation is per use, so a page that issues several requests at once —
     * the common case, since this authenticator runs precisely when there is
     * no session yet — has them all arrive carrying the same value. One wins
     * the rotation; the others were read from the store before it landed, or
     * after, and either way present a value that is no longer current. Without
     * a grace window that is indistinguishable from a replayed cookie, and the
     * theft response logs the user out of every device — a self-inflicted
     * lockout on an ordinary page load.
     *
     * The window is short by design: it is sized for requests already in
     * flight, not for a thief sitting on a captured cookie.
     */
    private const PARALLEL_REQUEST_GRACE_SECONDS = 60;

    /** @var array<string, mixed> */
    private array $options;

    /**
     * Set during a persistent-mode authenticate() when the token value is
     * rotated: the fresh Set-Cookie header the firewall must attach to the
     * response so the browser stores the new value. Null in signature mode or
     * when nothing was rotated.
     */
    private ?string $pendingCookieHeader = null;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private UserProviderInterface $userProvider,
        array $options = [],
        private ?RememberMeTokenProviderInterface $tokenProvider = null,
    ) {
        $this->options = array_merge([
            'secret' => null,
            'cookie_name' => 'REMEMBERME',
            'cookie_lifetime' => 2_592_000,
            'cookie_path' => '/',
            'cookie_domain' => null,
            'cookie_secure' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            // Login-form field that opts a user into a persistent session. The
            // firewall reads this on interactive login success to decide whether
            // to auto-issue the cookie (mirrors Symfony's `_remember_me`).
            'remember_parameter' => '_remember_me',
        ], $options);

        if (empty($this->options['secret'])) {
            throw new \InvalidArgumentException('RememberMe secret must be configured.');
        }
    }

    /**
     * Whether this authenticator persists tokens server-side (series + rotating
     * value) — enabling per-device revocation and cookie-theft detection —
     * rather than relying on a stateless signature.
     */
    public function isPersistent(): bool
    {
        return null !== $this->tokenProvider;
    }

    /**
     * The rotated cookie the firewall must re-send after a persistent-mode
     * restore, or null if nothing rotated this request. Consumed once.
     */
    public function consumePendingCookieHeader(): ?string
    {
        $header = $this->pendingCookieHeader;
        $this->pendingCookieHeader = null;

        return $header;
    }

    public function supports(ServerRequestInterface $request): bool
    {
        return is_string($request->getCookieParams()[$this->options['cookie_name']] ?? null);
    }

    /**
     * @throws AuthenticationException
     */
    public function authenticate(ServerRequestInterface $request): UserInterface
    {
        // Never carry a rotation queued by an earlier request on a reused
        // instance: a header minted for user A must not ride out on B's
        // response.
        $this->pendingCookieHeader = null;

        $cookieData = $this->decodeCookie($request);

        if (null !== $this->tokenProvider) {
            return $this->authenticatePersistent($cookieData, $this->tokenProvider);
        }

        // identifier:expires:hash, split from the right: the hash and the
        // expiry never contain a colon, the identifier may.
        $lastColon = strrpos($cookieData, ':');
        $middleColon = false === $lastColon ? false : strrpos(substr($cookieData, 0, $lastColon), ':');

        if (false === $lastColon || false === $middleColon || 0 === $middleColon) {
            throw new AuthenticationException('Invalid remember me cookie structure.');
        }

        $identifier = substr($cookieData, 0, $middleColon);
        $expires = substr($cookieData, $middleColon + 1, $lastColon - $middleColon - 1);
        $hash = substr($cookieData, $lastColon + 1);

        if ('' === $hash || !ctype_digit($expires)) {
            throw new AuthenticationException('Invalid remember me cookie structure.');
        }

        if ((int) $expires < time()) {
            throw new AuthenticationException('Remember me cookie has expired.');
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($identifier);
        } catch (UserNotFoundException $e) {
            throw new AuthenticationException('User not found for remember me cookie.', 0, $e);
        }

        $expectedHash = $this->generateHash($identifier, (int) $expires, $this->userStateFingerprint($user));
        if (!hash_equals($expectedHash, $hash)) {
            throw new AuthenticationException('Invalid remember me cookie signature.');
        }

        return $user;
    }

    /**
     * The request's remember-me cookie, base64-decoded.
     *
     * A cookie the SAPI parsed into an array (`REMEMBERME[a]=x`) is not a
     * credential and must fail like any other malformed one, not as a
     * TypeError the firewall does not catch.
     *
     * @throws AuthenticationException
     */
    private function decodeCookie(ServerRequestInterface $request): string
    {
        $cookieValue = $request->getCookieParams()[$this->options['cookie_name']] ?? null;

        if (!is_string($cookieValue) || '' === $cookieValue) {
            throw new AuthenticationException('Remember me cookie is empty.');
        }

        $cookieData = base64_decode($cookieValue, true);
        if (false === $cookieData) {
            throw new AuthenticationException('Invalid remember me cookie format.');
        }

        return $cookieData;
    }

    /**
     * Revoke the server-side series behind the request's remember-me cookie,
     * so a copy of that cookie stops working everywhere, not just in the
     * browser that receives the clear-cookie header. A no-op in signature
     * mode (nothing is stored) and for a missing or malformed cookie: this
     * runs on logout, where a bad cookie is not an error worth failing on.
     */
    public function revoke(ServerRequestInterface $request): void
    {
        if (null === $this->tokenProvider) {
            return;
        }

        try {
            $cookieData = $this->decodeCookie($request);
        } catch (AuthenticationException) {
            return;
        }

        $series = explode(':', $cookieData, 2)[0];

        if ('' !== $series) {
            $this->tokenProvider->deleteTokenBySeries($series);
        }
    }

    /**
     * Persistent-mode authentication (series + rotating value).
     *
     * A known series presented with a value that is neither the current one
     * nor the one it just replaced is unambiguous cookie theft: the legitimate
     * client rotated on its last use, so anything older is a replayed copy. We
     * revoke every token for the user (logging out all devices) and raise
     * CookieTheftException. On success the value is rotated and a fresh cookie
     * is queued for the response.
     *
     * The one-rotation-behind tolerance is what keeps concurrent requests from
     * reading as theft — see PARALLEL_REQUEST_GRACE_SECONDS.
     *
     * @throws AuthenticationException
     */
    private function authenticatePersistent(string $cookieData, RememberMeTokenProviderInterface $tokenProvider): UserInterface
    {
        $parts = explode(':', $cookieData, 2);
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new AuthenticationException('Invalid remember me cookie structure.');
        }

        [$series, $value] = $parts;
        $now = time();

        $token = $tokenProvider->loadTokenBySeries($series);
        if (null === $token) {
            throw new AuthenticationException('Remember me token not found.');
        }

        $presentedHash = $this->hashValue($value);
        $isCurrentValue = hash_equals($token->tokenValue, $presentedHash);

        if (!$isCurrentValue && !$token->acceptsPreviousValue($presentedHash, $now)) {
            // Theft: known series, and a value that is neither the current one
            // nor the one it just replaced. Revoke everything for this user.
            $tokenProvider->deleteTokensByUserIdentifier($token->userIdentifier);

            throw new CookieTheftException(userIdentifier: $token->userIdentifier);
        }

        if ($token->lastUsed + (int) $this->options['cookie_lifetime'] < $now) {
            $tokenProvider->deleteTokenBySeries($series);

            throw new AuthenticationException('Remember me cookie has expired.');
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($token->userIdentifier);
        } catch (UserNotFoundException $e) {
            $tokenProvider->deleteTokenBySeries($series);

            throw new AuthenticationException('User not found for remember me cookie.', 0, $e);
        }

        // The token was issued under a password the user has since changed (or
        // carries no fingerprint at all). Only this series is dropped: tokens
        // issued after the change are still good, and older ones fail here too.
        if (!hash_equals($this->userStateFingerprint($user), $token->passwordFingerprint)) {
            $tokenProvider->deleteTokenBySeries($series);

            throw new AuthenticationException('Remember me token predates a password change.');
        }

        // Only the request holding the current value rotates. One presenting
        // the previous value is a straggler from a rotation that already
        // happened: the winner's response carries the new cookie, so this one
        // authenticates and leaves the cookie untouched.
        if ($isCurrentValue) {
            $this->rotate($tokenProvider, $token, $now);
        }

        return $user;
    }

    /**
     * Rotate the value on a series, keeping the replaced value acceptable for
     * the grace window, and queue the fresh cookie.
     *
     * The store decides whether this rotation lands: a concurrent request may
     * have rotated the same series between our read and this write, and the
     * compare-and-swap reports that as false. The loser must not queue a
     * cookie — the value it minted was never stored, so sending it would
     * replace the winner's live cookie with one the store has never seen and
     * turn the next request into a theft report.
     */
    private function rotate(RememberMeTokenProviderInterface $tokenProvider, PersistentToken $token, int $now): void
    {
        $newValue = $this->randomValue();

        $rotated = $tokenProvider->updateExistingToken(
            new PersistentToken(
                userIdentifier: $token->userIdentifier,
                series: $token->series,
                tokenValue: $this->hashValue($newValue),
                lastUsed: $now,
                previousTokenValue: $token->tokenValue,
                previousValueExpiresAt: $now + self::PARALLEL_REQUEST_GRACE_SECONDS,
                passwordFingerprint: $token->passwordFingerprint,
            ),
            $token->tokenValue,
        );

        if ($rotated) {
            $this->pendingCookieHeader = $this->buildSetCookieHeader($this->encodeCookie($token->series, $newValue));
        }
    }

    public function createToken(UserInterface $user, string $firewallName): TokenInterface
    {
        return new RememberMeToken($user, $firewallName, $this->options['secret'], $user->getRoles());
    }

    /**
     * Returns a 401 response to satisfy the firewall contract. The remember-me
     * authenticator typically isn't an API entry point, so callers usually
     * fall through to another authenticator instead of surfacing this body.
     *
     * The body is intentionally generic — the cookie-specific failure reason
     * (expired / bad signature / structural error) stays in the log so it
     * doesn't help an attacker probe cookie validity.
     *
     * @throws \JsonException
     */
    public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface
    {
        return Response::json([
            'error' => 'invalid_token',
            'error_description' => 'Authentication required.',
        ], 401);
    }

    public function generateRememberMeCookie(UserInterface $user): string
    {
        // Persistent mode: mint a new series + value and store the value hash.
        if (null !== $this->tokenProvider) {
            $series = $this->randomValue();
            $value = $this->randomValue();
            $this->tokenProvider->createNewToken(new PersistentToken(
                userIdentifier: $user->getUserIdentifier(),
                series: $series,
                tokenValue: $this->hashValue($value),
                lastUsed: time(),
                passwordFingerprint: $this->userStateFingerprint($user),
            ));

            return $this->encodeCookie($series, $value);
        }

        $identifier = $user->getUserIdentifier();
        $expires = time() + $this->options['cookie_lifetime'];
        $hash = $this->generateHash($identifier, $expires, $this->userStateFingerprint($user));

        $cookieData = sprintf('%s:%d:%s', $identifier, $expires, $hash);

        return base64_encode($cookieData);
    }

    /**
     * A URL-safe, colon-free high-entropy value (usable as a cookie series or
     * value without clashing with the ':' field separator).
     */
    private function randomValue(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function hashValue(#[\SensitiveParameter] string $value): string
    {
        return hash('sha256', $value);
    }

    private function encodeCookie(string $series, #[\SensitiveParameter] string $value): string
    {
        return base64_encode($series.':'.$value);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCookieOptions(): array
    {
        return [
            'expires' => time() + $this->options['cookie_lifetime'],
            'path' => $this->options['cookie_path'],
            'domain' => $this->options['cookie_domain'],
            'secure' => $this->options['cookie_secure'],
            'httponly' => $this->options['cookie_httponly'],
            'samesite' => $this->options['cookie_samesite'],
        ];
    }

    public function getCookieName(): string
    {
        return $this->options['cookie_name'];
    }

    /**
     * The login-form field name that opts into a persistent session.
     */
    public function getRememberParameter(): string
    {
        return $this->options['remember_parameter'];
    }

    /**
     * Build a Set-Cookie header value carrying an already-signed cookie value.
     *
     * The counterpart to buildClearCookieHeader(): the flags are identical, so
     * the cookie issued here is later matched and overwritten by the logout
     * clear-cookie header rather than lingering as a second cookie.
     */
    public function buildSetCookieHeader(string $value): string
    {
        $expires = time() + $this->options['cookie_lifetime'];

        $parts = [
            $this->options['cookie_name'].'='.$value,
            'Path='.$this->options['cookie_path'],
            'Max-Age='.$this->options['cookie_lifetime'],
            'Expires='.gmdate('D, d M Y H:i:s', $expires).' GMT',
        ];

        if (!empty($this->options['cookie_domain'])) {
            $parts[] = 'Domain='.$this->options['cookie_domain'];
        }
        if ($this->options['cookie_secure']) {
            $parts[] = 'Secure';
        }
        if ($this->options['cookie_httponly']) {
            $parts[] = 'HttpOnly';
        }
        if (!empty($this->options['cookie_samesite'])) {
            $parts[] = 'SameSite='.ucfirst((string) $this->options['cookie_samesite']);
        }

        return implode('; ', $parts);
    }

    /**
     * Convenience wrapper: sign a fresh cookie for the user and wrap it in a
     * Set-Cookie header, ready to attach to a response.
     */
    public function buildRememberMeCookieHeader(UserInterface $user): string
    {
        return $this->buildSetCookieHeader($this->generateRememberMeCookie($user));
    }

    /**
     * Build a Set-Cookie header value that immediately expires the remember-me
     * cookie. Emitted on logout — without it the cookie survives the session
     * invalidation and silently re-authenticates the user on the next request
     * (incomplete logout).
     *
     * Flags mirror getCookieOptions() so the browser matches and overwrites the
     * original cookie rather than setting a second one.
     */
    public function buildClearCookieHeader(): string
    {
        $parts = [
            $this->options['cookie_name'].'=deleted',
            'Path='.$this->options['cookie_path'],
            'Expires=Thu, 01 Jan 1970 00:00:00 GMT',
            'Max-Age=0',
        ];

        if (!empty($this->options['cookie_domain'])) {
            $parts[] = 'Domain='.$this->options['cookie_domain'];
        }
        if ($this->options['cookie_secure']) {
            $parts[] = 'Secure';
        }
        if ($this->options['cookie_httponly']) {
            $parts[] = 'HttpOnly';
        }
        if (!empty($this->options['cookie_samesite'])) {
            $parts[] = 'SameSite='.ucfirst((string) $this->options['cookie_samesite']);
        }

        return implode('; ', $parts);
    }

    /**
     * Derive a per-user fingerprint that changes when the user's password is
     * rotated. Mixed into the cookie HMAC in signature mode and stored with the
     * token in persistent mode, it invalidates outstanding remember-me cookies
     * after a password change.
     *
     * For users without password authentication, returns an empty string.
     */
    private function userStateFingerprint(UserInterface $user): string
    {
        if ($user instanceof PasswordAuthenticatedUserInterface) {
            $password = $user->getPassword();
            if (null !== $password && '' !== $password) {
                return hash('sha256', $password);
            }
        }

        return '';
    }

    private function generateHash(string $identifier, int $expires, string $userFingerprint): string
    {
        return hash_hmac(
            'sha256',
            sprintf('%s:%d:%s', $identifier, $expires, $userFingerprint),
            $this->options['secret'],
        );
    }
}
