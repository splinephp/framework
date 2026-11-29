<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Csrf;

/**
 * CSRF Token Value Object.
 *
 * Represents a CSRF token with its identifier and value.
 * Immutable by design.
 *
 * @author    Bernhard Schussek <bschussek@gmail.com>
 *
 * @see       https://github.com/symfony/security-csrf
 *
 * @copyright Fabien Potencier <fabien@symfony.com>
 * @license   https://opensource.org/licenses/MIT
 */
class CsrfToken
{
    private string $id;
    private string $value;

    /**
     * @param string $id    Token identifier (e.g., 'login', 'delete_user')
     * @param string $value Token value (random string)
     */
    public function __construct(string $id, string $value)
    {
        if ('' === $id) {
            throw new \InvalidArgumentException('CSRF token ID cannot be empty');
        }

        if ('' === $value) {
            throw new \InvalidArgumentException('CSRF token value cannot be empty');
        }

        $this->id = $id;
        $this->value = $value;
    }

    /**
     * Get the token identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Get the token value.
     */
    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * Get string representation (returns value for convenience).
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
