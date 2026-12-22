<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

/**
 * This class provides a collection of utility functions for functional programming in PHP.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class Func
{
    /**
     * Compose functions right to left, as in mathematics:
     * `compose($f, $g)($x)` is `$f($g($x))`.
     *
     * The rightmost function receives all the arguments; every other one
     * receives the result of the function to its right. Without functions,
     * the composition returns its first argument unchanged.
     *
     * @param callable ...$fns the functions to compose, applied last to first
     */
    public static function compose(callable ...$fns): \Closure
    {
        if ([] === $fns) {
            return static fn (mixed $value = null): mixed => $value;
        }

        $fns = array_reverse($fns);
        $first = array_shift($fns);

        return static function (mixed ...$args) use ($first, $fns): mixed {
            return self::reduce(
                static fn (mixed $value, callable $fn): mixed => $fn($value),
                $fns,
                $first(...$args),
            );
        };
    }

    /**
     * Pass a value through functions left to right, in reading order:
     * `pipe($x, $f, $g)` is `$g($f($x))`.
     *
     * Without functions, the value is returned unchanged.
     *
     * @param mixed    $data   the value to pass through
     * @param callable ...$fns the functions to apply, first to last
     */
    public static function pipe(mixed $data, callable ...$fns): mixed
    {
        return self::reduce(
            static fn (mixed $value, callable $fn): mixed => $fn($value),
            $fns,
            $data,
        );
    }

    /**
     * Reduce an iterable collection using a given callable function.
     *
     * @param callable   $fn      called with the accumulator, each value and its key
     * @param iterable   $coll    the iterable collection to be reduced
     * @param mixed|null $initial an optional initial value for the reduction
     *
     * @return mixed the result of the reduction
     */
    public static function reduce(callable $fn, iterable $coll, mixed $initial = null): mixed
    {
        $acc = $initial;

        foreach ($coll as $key => $value) {
            $acc = $fn($acc, $value, $key);
        }

        return $acc;
    }
}
