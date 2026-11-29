<?php

declare(strict_types=1);

namespace Spline\Framework\Security\Exception;

/**
 * Exception thrown when attempting to authenticate with expired credentials.
 *
 * @author    Fabien Potencier <fabien@symfony.com>
 * @author    Alexander <iam.asm89@gmail.com>
 *
 * @see       https://github.com/symfony/security-core
 *
 * @copyright Fabien Potencier <fabien@symfony.com>
 * @license   https://opensource.org/licenses/MIT
 */
class CredentialsExpiredException extends AccountStatusException
{
    public function getMessageKey(): string
    {
        return 'Your credentials have expired. Please reset your password.';
    }
}
