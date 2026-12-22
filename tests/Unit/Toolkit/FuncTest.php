<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Toolkit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Toolkit\Func;

#[CoversClass(Func::class)]
class FuncTest extends TestCase
{
    /**
     * @return list<\Closure(int): int>
     */
    private static function steps(): array
    {
        return [
            static fn (int $x): int => $x + 1,
            static fn (int $x): int => $x * 2,
            static fn (int $x): int => $x - 3,
        ];
    }

    public function testComposeAppliesRightToLeft(): void
    {
        // (5 - 3) * 2 + 1
        $this->assertSame(5, Func::compose(...self::steps())(5));
    }

    public function testComposeOfOneFunctionIsThatFunction(): void
    {
        $this->assertSame(6, Func::compose(static fn (int $x): int => $x + 1)(5));
    }

    public function testComposeGivesAllArgumentsToTheRightmostFunction(): void
    {
        $sum = static fn (int ...$numbers): int => array_sum($numbers);
        $double = static fn (int $x): int => $x * 2;

        $this->assertSame(12, Func::compose($double, $sum)(1, 2, 3));
    }

    public function testComposeWithoutFunctionsIsIdentity(): void
    {
        $this->assertSame(5, Func::compose()(5));
        $this->assertNull(Func::compose()());
    }

    public function testPipeAppliesLeftToRight(): void
    {
        // (5 + 1) * 2 - 3
        $this->assertSame(9, Func::pipe(5, ...self::steps()));
    }

    public function testPipeWithoutFunctionsReturnsTheValue(): void
    {
        $this->assertSame(5, Func::pipe(5));
    }

    public function testPipeIsComposeReversed(): void
    {
        $this->assertSame(
            Func::compose(...array_reverse(self::steps()))(5),
            Func::pipe(5, ...self::steps()),
        );
    }

    public function testReduce(): void
    {
        $sumFn = static fn (int $acc, int $value): int => $acc + $value;

        $this->assertSame(15, Func::reduce($sumFn, [1, 2, 3, 4, 5], 0));
    }

    public function testReducePassesKeys(): void
    {
        $keys = Func::reduce(
            static fn (array $acc, mixed $value, string $key): array => [...$acc, $key],
            ['a' => 1, 'b' => 2],
            [],
        );

        $this->assertSame(['a', 'b'], $keys);
    }
}
