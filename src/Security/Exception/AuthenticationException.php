<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\User\UserInterface;

/**
 * @author    Maarten Thiebou
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class AuthenticationException extends RuntimeException
{
    private ?TokenInterface $token = null;
    public ?UserInterface $user = null;

    public function getToken(): ?TokenInterface
    {
        return $this->token;
    }

    public function setToken(#[\SensitiveParameter] TokenInterface $token): void
    {
        $this->token = $token;
    }

    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    public function setUser(?UserInterface $user): void
    {
        $this->user = $user;
    }

    /**
     * Returns all the necessary state of the object for serialization purposes.
     *
     * There is no need to serialize any entry, they should be returned as-is.
     * If you extend this method, keep in mind you MUST guarantee parent data is present in the state.
     * Here is an example of how to extend this method:
     * <code>
     *     public function __serialize(): array
     *     {
     *         return [$this->childAttribute, parent::__serialize()];
     *     }
     * </code>
     *
     * @see __unserialize()
     */
    public function __serialize(): array
    {
        return [$this->token, $this->user, $this->code, $this->message, $this->file, $this->line];
    }

    /**
     * Restores the object state from an array given by __serialize().
     *
     * There is no need to unserialize any entry in $data, they are already ready-to-use.
     * If you extend this method, keep in mind you MUST pass the parent data to its respective class.
     * Here is an example of how to extend this method:
     * <code>
     *     public function __unserialize(array $data): void
     *     {
     *         [$this->childAttribute, $parentData] = $data;
     *         parent::__unserialize($parentData);
     *     }
     * </code>
     *
     * @see __serialize()
     *
     * @param array<int|string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        [$this->token, $this->user, $this->code, $this->message, $this->file, $this->line] = $data;
    }

    /**
     * Message key to be used by the translation component.
     */
    public function getMessageKey(): string
    {
        return 'An authentication exception occurred.';
    }

    /**
     * Message data to be used by the translation component.
     *
     * @return array<string, mixed>
     */
    public function getMessageData(): array
    {
        return [];
    }
}
