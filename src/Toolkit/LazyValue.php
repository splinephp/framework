<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

/**
 * A value that is computed when it is asked for, and not before.
 *
 * The wrapper matters as much as the deferral: a bare closure is caught by
 * `is_callable()`, so code that computes callables on sight cannot tell a
 * value-to-compute from a closure that is itself the value. A LazyValue is
 * not callable, so it travels through such code untouched and is resolved
 * only where someone knows to ask.
 *
 * @author    Nico Hoffmann <nico@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
final class LazyValue
{
    private function __construct(private readonly \Closure $value)
    {
    }

    public static function of(\Closure $value): self
    {
        return new self($value);
    }

    /**
     * Compute the value.
     *
     * Nothing is memoised: resolving twice computes twice, so a caller that
     * needs it more than once holds on to the result.
     */
    public function resolve(mixed ...$args): mixed
    {
        return ($this->value)(...$args);
    }

    /**
     * Resolve a value, or every lazy value nested in an array.
     */
    public static function unwrap(mixed $data, mixed ...$args): mixed
    {
        if (is_array($data)) {
            return A::map($data, static fn (mixed $value): mixed => self::unwrap($value, ...$args));
        }

        return $data instanceof self ? $data->resolve(...$args) : $data;
    }
}
