<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Module\Bare;

use Spline\Framework\Module\AbstractModule;

/**
 * Fixture module with no config, no services file and no conventional
 * directories — every convention must degrade to an empty contribution.
 */
final class BareModule extends AbstractModule
{
}
