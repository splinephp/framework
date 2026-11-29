<?php

declare(strict_types=1);

use Spline\Framework\Routing\RedirectConfigurator;

return function (RedirectConfigurator $redirects): void {
    $redirects
        ->redirect('/a', '/b')
        ->redirect('/b', '/c')
        ->redirect('/c', '/a')
        ->redirect('/self', '/self');
};
