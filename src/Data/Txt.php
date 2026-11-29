<?php

declare(strict_types=1);

namespace Spline\Framework\Data;

use Spline\Framework\Toolkit\A;
use Spline\Framework\Toolkit\Str;

/**
 * Kirby Txt Data Handler.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
class Txt extends Handler
{
    /**
     * Converts an array to an encoded Kirby txt string.
     */
    public static function encode(mixed $data): string
    {
        $result = [];

        foreach (A::wrap($data) as $key => $value) {
            if (true === empty($key) || null === $value) {
                continue;
            }

            $key = Str::ucfirst(Str::slug($key));
            $value = static::encodeValue($value);
            $result[$key] = static::encodeResult($key, $value);
        }

        return implode("\n\n----\n\n", $result);
    }

    /**
     * Helper for converting the value.
     *
     * @param array<int|string, mixed>|bool|float|int|string $value
     */
    protected static function encodeValue(array|bool|float|int|string $value): string
    {
        // avoid problems with certain values: booleans would otherwise
        // become '1'/'', empty arrays a YAML '[]', floats a localized string
        $value = match (true) {
            true === $value => 'true',
            false === $value => 'false',
            is_array($value) => [] === $value ? '' : Data::encode($value, 'yaml'),
            is_float($value) => Str::float($value),
            default => (string) $value,
        };

        // escape accidental dividers within a field
        return preg_replace('!(?<=\n|^)----!', '\\----', $value) ?? $value;
    }

    /**
     * Helper for converting the key and value to the result string.
     */
    protected static function encodeResult(string $key, string $value): string
    {
        $value = trim($value);
        $result = $key.':';

        // multi-line content
        $result .= match (preg_match('!\R!', $value)) {
            1 => "\n\n",
            default => ' ',
        };

        $result .= $value;

        return $result;
    }

    /**
     * Parses a Kirby txt string and returns a multi-dimensional array.
     *
     * @return array<string, mixed>
     */
    public static function decode(mixed $string): array
    {
        if (null === $string || '' === $string) {
            return [];
        }

        if (true === is_array($string)) {
            return $string;
        }

        if (false === is_string($string)) {
            throw new \InvalidArgumentException('Invalid TXT data; please pass a string');
        }

        // remove Unicode BOM at the beginning of the file
        if (true === Str::startsWith($string, "\xEF\xBB\xBF")) {
            $string = substr($string, 3);
        }

        // explode all fields by the line separator
        $fields = preg_split('!\n----\s*\n*!', $string) ?: [];

        // start the data array
        $data = [];

        // loop through all fields and add them to the content
        foreach ($fields as $field) {
            if (!($pos = strpos($field, ':'))) {
                continue;
            }

            $key = strtolower(trim(substr($field, 0, $pos)));
            $key = str_replace(['-', ' '], '_', $key);

            // Don't add fields with empty keys (a key of "0" is valid)
            if ('' === $key) {
                continue;
            }

            $value = trim(substr($field, $pos + 1));

            // unescape escaped dividers within a field
            $data[$key] = preg_replace(
                '!(?<=\n|^)\\\\----!',
                '----',
                $value
            );
        }

        return $data;
    }
}
