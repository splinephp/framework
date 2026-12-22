<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Routing\fixtures\json_api;

use Doctrine\ORM\Mapping as ORM;

/** Asks for every operation, but Doctrine maps it read-only. */
#[ORM\Entity(readOnly: true)]
class Report extends Article
{
    public static function getResourceKey(): string
    {
        return 'report';
    }
}
