<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Toolkit;

use PHPUnit\Framework\TestCase;
use Spline\Framework\Toolkit\LazyValue;

final class LazyValueTest extends TestCase
{
    public function testItComputesNothingUntilResolved(): void
    {
        $runs = new \ArrayObject();
        $lazy = LazyValue::of(static function () use ($runs): string {
            $runs->append(true);

            return 'computed';
        });

        self::assertCount(0, $runs, 'Wrapping computes nothing.');
        self::assertSame('computed', $lazy->resolve());
        self::assertCount(1, $runs);
    }

    public function testItPassesArgumentsThrough(): void
    {
        $lazy = LazyValue::of(static fn (int $a, int $b): int => $a + $b);

        self::assertSame(3, $lazy->resolve(1, 2));
    }

    public function testItIsNotCallable(): void
    {
        $lazy = LazyValue::of(static fn (): string => 'value');
        $closure = static fn (): string => 'value';

        // The point of the wrapper: code that computes callables leaves it alone.
        self::assertSame([1 => $closure], array_filter([$lazy, $closure], is_callable(...)));
    }

    public function testUnwrapResolvesNestedValuesAndLeavesTheRestAlone(): void
    {
        $data = [
            'plain' => 1,
            'lazy' => LazyValue::of(static fn (): string => 'resolved'),
            'nested' => ['deep' => LazyValue::of(static fn (): int => 42)],
        ];

        self::assertSame(
            ['plain' => 1, 'lazy' => 'resolved', 'nested' => ['deep' => 42]],
            LazyValue::unwrap($data),
        );
    }

    public function testUnwrapSpreadsArgumentsIntoEveryValue(): void
    {
        $data = ['a' => LazyValue::of(static fn (int $n): int => $n * 2)];

        self::assertSame(['a' => 10], LazyValue::unwrap($data, 5));
    }
}
