<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Symfony;

use Psr\EventDispatcher\EventDispatcherInterface;
use Spline\Framework\Tests\App\GreetingDispatched;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Symfony calls every listener with ($event, $eventName, $dispatcher). */
final class ThreeArgListener
{
    #[AsEventListener]
    public function onGreeting(GreetingDispatched $event, string $eventName, EventDispatcherInterface $dispatcher): void
    {
        $event->seen[] = 'three:'.(str_contains($eventName, 'GreetingDispatched') ? 'name-ok' : 'name-BAD');
    }
}
