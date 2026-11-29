<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Token\Storage;

use Spline\Framework\Core\ResetInterface;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\Token\TokenStorageInterface;

/**
 * @author    Fabien Potencier <fabien@symfony.com>
 * @author    Johannes M. Schmitt <schmittjoh@gmail.com>
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright Fabien Potencier <fabien@symfony.com>
 * @license   https://opensource.org/licenses/MIT
 */
class TokenStorage implements TokenStorageInterface, ResetInterface
{
    private ?TokenInterface $token = null;
    private ?\Closure $initializer = null;

    public function getToken(): ?TokenInterface
    {
        if ($initializer = $this->initializer) {
            $this->initializer = null;
            $initializer();
        }

        return $this->token;
    }

    public function setToken(#[\SensitiveParameter] ?TokenInterface $token): void
    {
        if ($token) {
            // ensure any initializer is called
            $this->getToken();
        }

        $this->initializer = null;
        $this->token = $token;
    }

    public function setInitializer(?callable $initializer): void
    {
        $this->initializer = null === $initializer ? null : $initializer(...);
    }

    public function reset(): void
    {
        $this->setToken(null);
    }
}
