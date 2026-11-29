<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Authenticator;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\AuthenticationMethod;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Exception\UserNotFoundException;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\Token\UsernamePasswordToken;
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Security\User\PasswordUpgraderInterface;
use Spline\Framework\Security\User\UserInterface;
use Spline\Framework\Security\User\UserPasswordHasherInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Http\Response;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class BasicAuthenticator extends AbstractAuthenticator implements AmbientCredentialInterface, AttemptedIdentifierInterface, AuthenticationMethodsInterface
{
    /**
     * Pre-computed bcrypt hash of a random string. Used as a dummy target for
     * password verification when the user does not exist, so that the response
     * timing of "no such user" matches "wrong password".
     */
    private const DUMMY_HASH = '$2y$12$abcdefghijklmnopqrstuuGfQ7w0rqXjK0LhV0XjY6wWyJ4Z7lYqe';

    /** Same cap as UserPasswordHasher, for the path without an injected hasher. */
    private const MAX_PASSWORD_LENGTH = 4096;

    public function __construct(
        private UserProviderInterface $userProvider,
        private ?UserPasswordHasherInterface $passwordHasher = null,
        private ?BruteForceProtectionInterface $bruteForce = null,
    ) {
    }

    public function authenticationMethods(): array
    {
        return [AuthenticationMethod::PASSWORD];
    }

    public function supports(ServerRequestInterface $request): bool
    {
        $authHeader = $request->getHeaderLine('Authorization');

        return str_starts_with($authHeader, 'Basic ');
    }

    /**
     * @throws AuthenticationException
     */
    public function authenticate(ServerRequestInterface $request): UserInterface
    {
        [$identifier, $password] = $this->extractCredentials($request);
        $ipAddress = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        if ($this->bruteForce?->isLocked($identifier, $ipAddress)) {
            throw new AuthenticationException('Too many failed login attempts. Try again later.');
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($identifier);
        } catch (UserNotFoundException) {
            // Equalize timing so attackers cannot distinguish unknown users
            // from wrong passwords.
            $this->verifyDummyPassword($password);
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new AuthenticationException('Invalid credentials');
        }

        if (!$user instanceof PasswordAuthenticatedUserInterface) {
            $this->verifyDummyPassword($password);
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new AuthenticationException('Invalid credentials');
        }

        $valid = $this->isPasswordValid($user, $password);

        if (!$valid) {
            $this->bruteForce?->recordFailure($identifier, $ipAddress);
            throw new AuthenticationException('Invalid credentials');
        }

        $this->upgradePasswordIfNeeded($user, $password);
        $this->bruteForce?->recordSuccess($identifier, $ipAddress);

        return $user;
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

    public function unauthorizedResponse(ServerRequestInterface $request, AuthenticationException $exception): ResponseInterface
    {
        return Response::json(['error' => 'Invalid credentials.'], 401)
            ->withHeader('WWW-Authenticate', 'Basic realm="Access to the API"');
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

    public function createToken(UserInterface $user, string $firewallName): TokenInterface
    {
        return new UsernamePasswordToken($user, $firewallName, $user->getRoles());
    }

    public function attemptedIdentifier(ServerRequestInterface $request): ?string
    {
        try {
            return $this->extractCredentials($request)[0];
        } catch (AuthenticationException) {
            return null;
        }
    }

    /**
     * @return array{string, string}
     *
     * @throws AuthenticationException
     */
    private function extractCredentials(ServerRequestInterface $request): array
    {
        $authHeader = $request->getHeaderLine('Authorization');
        if (!str_starts_with($authHeader, 'Basic ')) {
            throw new AuthenticationException('Missing or invalid Authorization header.');
        }

        $base64Credentials = substr($authHeader, 6);
        $decoded = base64_decode($base64Credentials, true);
        if (false === $decoded || !str_contains($decoded, ':')) {
            throw new AuthenticationException('Invalid Basic authentication header.');
        }

        [$username, $password] = explode(':', $decoded, 2);

        if ('' === $username || '' === $password) {
            throw new AuthenticationException('Username and password cannot be empty.');
        }

        return [$username, $password];
    }
}
