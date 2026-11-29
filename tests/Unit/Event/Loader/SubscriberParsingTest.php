<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Event\Loader;

use PHPUnit\Framework\TestCase;
use Spline\Framework\Event\Loader\AttributeListenerLoader;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class SubscriberParsingTest extends TestCase
{
    private function loader(): AttributeListenerLoader
    {
        return new AttributeListenerLoader(new FileLocator([__DIR__]));
    }

    public function testEveryShapeAddSubscriberAccepts(): void
    {
        $listeners = $this->loader()->fromSubscriber(AllShapesSubscriber::class);

        $this->assertSame([
            ['event' => 'a', 'listener' => [AllShapesSubscriber::class, 'onA'], 'priority' => 0],
            ['event' => 'b', 'listener' => [AllShapesSubscriber::class, 'onB'], 'priority' => 5],
            ['event' => 'c', 'listener' => [AllShapesSubscriber::class, 'onC'], 'priority' => 10],
            ['event' => 'd', 'listener' => [AllShapesSubscriber::class, 'onD1'], 'priority' => 3],
            ['event' => 'd', 'listener' => [AllShapesSubscriber::class, 'onD2'], 'priority' => -1],
        ], $listeners);
    }

    public function testBeforeAfterWithoutPriorityIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"before"/"after"');

        $this->loader()->fromSubscriber(OrderedSubscriber::class);
    }
}

final class AllShapesSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'a' => 'onA',
            'b' => ['onB', 5],
            'c' => ['method' => 'onC', 'priority' => 10],
            'd' => [['onD1', 3], ['method' => 'onD2', 'priority' => -1]],
        ];
    }
}

final class OrderedSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['e' => ['method' => 'onE', 'after' => [AllShapesSubscriber::class, 'onA']]];
    }
}
