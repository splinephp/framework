<?php

declare(strict_types=1);

namespace Spline\Framework\Query;

use Spline\Framework\Toolkit\A;
use Spline\Framework\Toolkit\Collection;

/**
 * The Arguments class helps splitting a
 * parameter string into processable arguments.
 *
 * @author    Nico Hoffmann <nico@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @extends Collection<Argument>
 */
final class Arguments extends Collection implements Resolvable
{
    // skip all matches inside of parantheses
    public const NO_PNTH = '\([^)]+\)(*SKIP)(*FAIL)';
    // skip all matches inside of square brackets
    public const NO_SQBR = '\[[^]]+\](*SKIP)(*FAIL)';
    // skip all matches inside of double quotes
    public const NO_DLQU = '\"(?:[^"\\\\]|\\\\.)*\"(*SKIP)(*FAIL)';
    // skip all matches inside of single quotes
    public const NO_SLQU = '\'(?:[^\'\\\\]|\\\\.)*\'(*SKIP)(*FAIL)';
    // skip all matches inside of any of the above skip groups
    public const OUTSIDE =
        self::NO_PNTH.'|'.self::NO_SQBR.'|'.
        self::NO_DLQU.'|'.self::NO_SLQU;

    /**
     * Splits list of arguments into individual
     * Argument instances while respecting skip groups.
     */
    public static function factory(string $arguments): static
    {
        $arguments = A::map(
            // split by comma, but not inside skip groups
            preg_split('!,|'.self::OUTSIDE.'!', $arguments) ?: [],
            static fn ($argument) => Argument::factory($argument)
        );

        return new static($arguments);
    }

    /**
     * Resolve each argument, so that they can
     * passed together to the actual method call.
     *
     * @param array<string, mixed>|object $data
     *
     * @return list<mixed>
     */
    public function resolve(array|object $data = []): array
    {
        return array_values(A::map(
            $this->data,
            static fn ($argument) => $argument->resolve($data)
        ));
    }
}
