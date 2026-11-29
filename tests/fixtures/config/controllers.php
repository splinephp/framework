<?php

declare(strict_types=1);

use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Spline\Framework\Security\TwoFactor\TotpService;
use Spline\Framework\Tests\App\Controller\TwoFactorController;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

return [
    TwoFactorController::class => [
        TotpService::class,
        TokenStorageInterface::class,
        SessionInterface::class,
        CsrfTokenManagerInterface::class,
        UrlGeneratorInterface::class,
    ],
];
