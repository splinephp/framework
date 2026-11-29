<?php

declare(strict_types=1);

namespace Spline\Framework\Security\User;

use Spline\Framework\Security\Exception\AccountStatusException;

/**
 * Interface for checking user account status during authentication.
 *
 * @author    Fabien Potencier <fabien@symfony.com>
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright Fabien Potencier <fabien@symfony.com>
 * @license   https://opensource.org/licenses/MIT
 */
interface UserCheckerInterface
{
    /**
     * Checks the user account before authentication (pre-auth checks)
     * Verifies account status, expiration, and lock status.
     *
     * @throws AccountStatusException if the account cannot authenticate
     */
    public function checkPreAuth(UserInterface $user): void;

    /**
     * Checks the user account after authentication (post-auth checks)
     * Verifies credentials expiration and other post-login requirements.
     *
     * @throws AccountStatusException if there are post-auth issues
     */
    public function checkPostAuth(UserInterface $user): void;
}
