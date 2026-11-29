<?php

declare(strict_types=1);

use Spline\Framework\Tests\App\Controller\TestController;

return [
    // Test routes for authentication/firewall tests
    'login' => [
        'pattern' => '/login',
        'methods' => ['GET', 'POST'],
        'controller' => [TestController::class, 'login'],
    ],
    'logout' => [
        'pattern' => '/logout',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'logout'],
    ],
    'home' => [
        'pattern' => '/',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'index'],
    ],
    'session_status' => [
        'pattern' => '/session-status',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'sessionStatus'],
    ],
    'public' => [
        'pattern' => '/public',
        'methods' => ['GET', 'POST'],
        'controller' => [TestController::class, 'public'],
    ],
    'public_echo_body' => [
        'pattern' => '/public/echo-body',
        'methods' => ['POST'],
        'controller' => [TestController::class, 'echoBody'],
    ],
    'public_responsable' => [
        'pattern' => '/public/responsable',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'responsable'],
    ],
    'public_inertia' => [
        'pattern' => '/public/inertia',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'inertia'],
    ],
    'submit' => [
        'pattern' => '/submit',
        'methods' => ['POST'],
        'controller' => [TestController::class, 'submit'],
    ],
    'ordered_args' => [
        'pattern' => '/ordered/{slug}/{page}',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'ordered'],
    ],
    'api_me' => [
        'pattern' => '/api/me',
        'methods' => ['GET'],
        'controller' => [TestController::class, 'me'],
    ],
];
