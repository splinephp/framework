<?php

declare(strict_types=1);

use Spline\Framework\Tests\App\Entity\User;
use Spline\Framework\Tests\App\Entity\UserTotpSecret;
use Spline\Framework\Tests\App\Repository\UserRepository;
use Spline\Framework\Tests\App\Repository\UserTotpSecretRepository;

return [
    UserRepository::class => User::class,
    UserTotpSecretRepository::class => UserTotpSecret::class,
];
