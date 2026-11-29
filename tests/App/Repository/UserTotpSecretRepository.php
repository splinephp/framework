<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Repository;

use Doctrine\ORM\EntityRepository;
use Spline\Framework\Security\TwoFactor\UserTotpSecretInterface;
use Spline\Framework\Security\TwoFactor\UserTotpSecretRepositoryInterface;
use Spline\Framework\Security\User\UserInterface;

/**
 * @extends EntityRepository<UserTotpSecretInterface&object>
 */
class UserTotpSecretRepository extends EntityRepository implements UserTotpSecretRepositoryInterface
{
    /**
     * Find TOTP secret by user.
     */
    public function findByUser(UserInterface $user): ?UserTotpSecretInterface
    {
        return $this->findOneBy(['user' => $user]);
    }

    /**
     * Check if user has 2FA enabled.
     */
    public function isEnabledForUser(UserInterface $user): bool
    {
        $totpSecret = $this->findByUser($user);

        return null !== $totpSecret && $totpSecret->isEnabled() && $totpSecret->isConfirmed();
    }
}
