<?php

declare(strict_types=1);

use Spline\Framework\Routing\RedirectConfigurator;

return function (RedirectConfigurator $redirects): void {
    $redirects
        ->redirectToRoute('/old-blog', 'blog_index', [], 302)
        ->redirect('/a', '/b')
        ->redirect('/b', '/c');
};
