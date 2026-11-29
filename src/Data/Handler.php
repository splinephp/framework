<?php

declare(strict_types=1);

namespace Spline\Framework\Data;

use Spline\Framework\Toolkit\F;

/**
 * Base handler abstract,
 * which needs to be extended to
 * create valid data handlers.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
abstract class Handler
{
    /**
     * Parses an encoded string and returns a multi-dimensional array.
     *
     * @return array<array-key, mixed>
     *
     * @throws \Exception if the file can't be parsed
     */
    abstract public static function decode(mixed $string): array;

    /**
     * Converts an array to an encoded string.
     */
    abstract public static function encode(mixed $data): string;

    /**
     * Reads data from a file.
     *
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    public static function read(string $file): array
    {
        $contents = F::read($file);

        if (false === $contents) {
            throw new \Exception('The file "'.$file.'" does not exist or cannot be read');
        }

        return static::decode($contents);
    }

    /**
     * Writes data to a file.
     */
    public static function write(string $file, mixed $data = []): bool
    {
        return F::write($file, static::encode($data));
    }
}
