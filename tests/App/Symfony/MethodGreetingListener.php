<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Symfony;

use Spline\Framework\Tests\App\GreetingDispatched;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * On a method the attribute names the method by being there; the event still
 * comes from the parameter type.
 */
final class MethodGreetingListener
{
    #[AsEventListener]
    public function onGreeting(GreetingDispatched $event): void
    {
        $event->seen[] = 'method';
    }
}
