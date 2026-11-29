<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Token;

use Spline\Framework\Security\User\UserInterface;

/**
 * @author    Fabien Potencier <fabien@symfony.com>
 * @author    Johannes M. Schmitt <schmittjoh@gmail.com>
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright Fabien Potencier <fabien@symfony.com>
 * @license   https://opensource.org/licenses/MIT
 */
interface TokenInterface extends \Stringable
{
    /**
     * Returns a string representation of the Token.
     *
     * This is only to be used for debugging purposes.
     */
    public function __toString(): string;

    /**
     * Returns the user identifier used during authentication (e.g. a user's email address or username).
     */
    public function getUserIdentifier(): string;

    /**
     * Returns the user roles.
     *
     * @return string[]
     */
    public function getRoleNames(): array;

    /**
     * Returns a user representation.
     *
     * @see AbstractToken::setUser()
     */
    public function getUser(): ?UserInterface;

    /**
     * Sets the authenticated user in the token.
     *
     * @throws \InvalidArgumentException
     */
    public function setUser(UserInterface $user): void;

    /**
     * When each authentication method was last proven on this token, as
     * method => unix timestamp: `['pwd' => 1789140200]`. Methods are
     * {@see \Spline\Framework\Security\AuthenticationMethod} names. Empty for a
     * token nobody proved interactively, such as one restored from a
     * remember-me cookie.
     *
     * @return array<string, int>
     */
    public function getAuthenticationProofs(): array;

    /**
     * @param array<string, int> $proofs method => unix timestamp
     */
    public function setAuthenticationProofs(array $proofs): void;

    /**
     * Removes sensitive information from the token.
     * public function eraseCredentials(): void;.
     * /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array;

    /**
     * @param array<string, mixed> $attributes The token attributes
     */
    public function setAttributes(array $attributes): void;

    public function hasAttribute(string $name): bool;

    /**
     * @throws \InvalidArgumentException When attribute doesn't exist for this token
     */
    public function getAttribute(string $name): mixed;

    public function setAttribute(string $name, mixed $value): void;

    /**
     * Returns all the necessary state of the object for serialization purposes.
     */
    public function __serialize(): array;

    /**
     * Restores the object state from an array given by __serialize().
     *
     * @param array<int|string, mixed> $data
     */
    public function __unserialize(array $data): void;
}
