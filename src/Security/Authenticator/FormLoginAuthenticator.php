<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AuthenticationMethod;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Exception\BadCredentialsException;
use Spline\Framework\Security\Exception\InvalidCsrfTokenException;
use Spline\Framework\Security\Exception\TooManyLoginAttemptsException;
use Spline\Framework\Security\Exception\TwoFactorRequiredException;
use Spline\Framework\Security\Exception\UserNotFoundException;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\Token\UsernamePasswordToken;
use Spline\Framework\Security\TwoFactor\TwoFactorServiceInterface;
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Security\User\PasswordUpgraderInterface;
use Spline\Framework\Security\User\UserInterface;
use Spline\Framework\Security\User\UserPasswordHasherInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Http\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class FormLoginAuthenticator extends AbstractAuthenticator implements AttemptedIdentifierInterface, AuthenticationMethodsInterface
{
    /**
     * Fallback dummy hash used only when no UserPasswordHasher is injected.
     * If your real users are hashed with argon2id, this bcrypt dummy will
     * NOT match real-verify timing — inject a UserPasswordHasher for correct
     * timing-side-channel protection.
     */
    private const DUMMY_HASH = '$2y$12$abcdefghijklmnopqrstuuGfQ7w0rqXjK0LhV0XjY6wWyJ4Z7lYqe';

    /** Same cap as UserPasswordHasher, for the path without an injected hasher. */
    private const MAX_PASSWORD_LENGTH = 4096;

    /**
     * Cap the submitted username length. Symfony caps at 4096 to keep an
     * attacker from driving bcrypt/argon2 work with an oversized identifier.
     */
    private const MAX_USERNAME_LENGTH = 4096;

    /** @var array<string, mixed> */
    private array $options;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private UserProviderInterface $userProvider,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private FlashBagAwareSessionInterface $session,
        private ?TwoFactorServiceInterface $totpService = null,
        private ?UserPasswordHasherInterface $passwordHasher = null,
        private ?BruteForceProtectionInterface $bruteForce = null,
        array $options = [],
    ) {
        $this->options = array_merge([
            'username_parameter' => 'email',
            'password_parameter' => 'password',
            'check_path' => '/login',
            'login_path' => '/login',
            'two_factor_path' => '/2fa',
            'post_only' => true,
            'csrf_parameter' => '_csrf_token',
            'csrf_token_id' => 'authenticate',
        ], $options);
    }

    public function authenticationMethods(): array
    {
        return [AuthenticationMethod::PASSWORD];
    }

    public function supports(ServerRequestInterface $request): bool
    {
        if ($request->getUri()->getPath() !== $this->options['check_path']) {
            return false;
        }

        return !$this->options['post_only'] || 'POST' === $request->getMethod();
    }

    /**
     * @throws AuthenticationException
     */
    public function authenticate(ServerRequestInterface $request): UserInterface
    {
        [$identifier, $password] = $this->extractCredentials($request);
        $ipAddress = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        $this->validateCsrfToken($request);

        if ($this->bruteForce?->isLocked($identifier, $ipAddress)) {
            throw new TooManyLoginAttemptsException('Too many failed login attempts. Try again later.');
        }

        // Every credential failure throws BadCredentialsException so consumers
        // of getMessageKey() surface 'Invalid credentials.'. A user that does
        // not exist is deliberately indistinguishable from a wrong password.
        try {
            $user = $this->userProvider->loadUserByIdentifier($identifier);
        } catch (UserNotFoundException) {
            $this->verifyDummyPassword($password);
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new BadCredentialsException('User not found');
        }

        if (!$user instanceof PasswordAuthenticatedUserInterface) {
            $this->verifyDummyPassword($password);
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new BadCredentialsException('User is not password-authenticatable');
        }

        $valid = $this->isPasswordValid($user, $password);

        if (!$valid) {
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new BadCredentialsException('Invalid password');
        }

        $this->upgradePasswordIfNeeded($user, $password);

        if (null !== $this->totpService) {
            $totpSecret = $this->totpService->getTwoFactorSecret($user);

            if (null !== $totpSecret && $totpSecret->isEnabled()) {
                // 2FA is required but not yet provided — do not reset the
                // brute-force counter here; only a fully successful login should.
                throw new TwoFactorRequiredException($user);
            }
        }

        $this->bruteForce?->recordSuccess($identifier, $ipAddress);

        return $user;
    }

    private function verifyDummyPassword(#[\SensitiveParameter] string $password): void
    {
        if (null !== $this->passwordHasher) {
            $this->passwordHasher->verifyDummy($password);

            return;
        }
        if (strlen($password) > self::MAX_PASSWORD_LENGTH) {
            return;
        }
        password_verify($password, self::DUMMY_HASH);
    }

    /**
     * Whether the submitted password is valid for the user. Without an
     * injected hasher the check is a plain password_verify(), capped at the
     * same length UserPasswordHasher enforces so an oversized submission
     * cannot drive an argon2/bcrypt round.
     */
    private function isPasswordValid(PasswordAuthenticatedUserInterface $user, #[\SensitiveParameter] string $password): bool
    {
        if (null !== $this->passwordHasher) {
            return $this->passwordHasher->isPasswordValid($user, $password);
        }

        if (strlen($password) > self::MAX_PASSWORD_LENGTH) {
            return false;
        }

        return password_verify($password, (string) $user->getPassword());
    }

    /**
     * Transparently rehash the stored password after a successful login when
     * the hash is outdated and the provider supports upgrades.
     */
    private function upgradePasswordIfNeeded(PasswordAuthenticatedUserInterface $user, #[\SensitiveParameter] string $password): void
    {
        if (null === $this->passwordHasher
            || !$this->userProvider instanceof PasswordUpgraderInterface
            || !$this->passwordHasher->needsRehash($user)) {
            return;
        }

        $this->userProvider->upgradePassword($user, $this->passwordHasher->hashPassword($user, $password));
    }

    /**
     * Handle unauthorized response for Inertia.js.
     *
     * Inertia expects redirects (303) for navigation and reads errors from
     * session-flashed messages. getMessageKey() is the user-safe message —
     * a user that does not exist reads as 'Invalid credentials.', never as
     * anything that leaks whether the username exists.
     */
    public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface
    {
        if ($exception instanceof TwoFactorRequiredException) {
            return Response::redirect($this->options['two_factor_path'], 303);
        }

        $this->session->getFlashBag()->add('error', $exception->getMessageKey());

        if ($this->isInertiaRequest($request)) {
            return Response::redirect($this->options['login_path'], 303);
        }

        return Response::redirect($this->options['login_path']);
    }

    private function isInertiaRequest(ServerRequestInterface $request): bool
    {
        return $request->hasHeader('X-Inertia');
    }

    public function createToken(UserInterface $user, string $firewallName): TokenInterface
    {
        return new UsernamePasswordToken($user, $firewallName, $user->getRoles());
    }

    public function attemptedIdentifier(ServerRequestInterface $request): ?string
    {
        $parsedBody = $request->getParsedBody();
        $username = is_array($parsedBody) ? ($parsedBody[$this->options['username_parameter']] ?? null) : null;

        if (!is_string($username) || '' === trim($username)) {
            return null;
        }

        // Bounded like the credential itself: an oversized value must not
        // reach a log or a mail either.
        return substr(trim($username), 0, self::MAX_USERNAME_LENGTH);
    }

    /**
     * @return array{string, string}
     *
     * @throws AuthenticationException
     */
    private function extractCredentials(ServerRequestInterface $request): array
    {
        $parsedBody = $request->getParsedBody();
        if (!is_array($parsedBody)) {
            throw new BadCredentialsException('Username and password cannot be empty.');
        }

        $username = $parsedBody[$this->options['username_parameter']] ?? '';
        $password = $parsedBody[$this->options['password_parameter']] ?? '';

        $username = is_string($username) ? trim($username) : '';
        $password = is_string($password) ? $password : '';

        if ('' === $username || '' === $password) {
            throw new BadCredentialsException('Username and password cannot be empty.');
        }

        if (strlen($username) > self::MAX_USERNAME_LENGTH) {
            throw new BadCredentialsException('Invalid username.');
        }

        return [$username, $password];
    }

    /**
     * @throws InvalidCsrfTokenException
     */
    private function validateCsrfToken(ServerRequestInterface $request): void
    {
        $parsedBody = $request->getParsedBody();
        $csrfToken = is_array($parsedBody) ? ($parsedBody[$this->options['csrf_parameter']] ?? null) : null;

        if (!is_string($csrfToken) || '' === $csrfToken) {
            throw new InvalidCsrfTokenException('CSRF token is missing');
        }

        if (!$this->csrfTokenManager->validateToken($this->options['csrf_token_id'], $csrfToken)) {
            throw new InvalidCsrfTokenException('CSRF token is invalid');
        }
    }
}
