<?php

declare(strict_types=1);

namespace Spline\Framework\Data;

use Spline\Framework\Toolkit\F;

/**
 * Reader and write of PHP files with data in a returned array.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
class PHP extends Handler
{
    /**
     * Converts an array to PHP file content.
     *
     * @param string $indent For internal use only
     */
    public static function encode(mixed $data, string $indent = ''): string
    {
        switch (gettype($data)) {
            case 'array':
                $indexed = array_is_list($data);
                $array = [];

                foreach ($data as $key => $value) {
                    $array[] = "{$indent}    ".($indexed ? '' : static::encode($key).' => ').static::encode($value, "{$indent}    ");
                }

                return "[\n".implode(",\n", $array)."\n".$indent.']';
            case 'boolean':
                return $data ? 'true' : 'false';
            case 'integer':
            case 'double':
                return (string) $data;
            default:
                return var_export($data, true);
        }
    }

    /**
     * PHP strings shouldn't be decoded manually.
     *
     * @return array<string, mixed>
     */
    public static function decode(mixed $string): array
    {
        throw new \BadMethodCallException('The PHP::decode() method is not implemented');
    }

    /**
     * Reads data from a file.
     *
     * @return array<string, mixed>
     *
     * @throws \Exception      if the file does not exist
     * @throws \LogicException if the file produces output
     */
    public static function read(string $file): array
    {
        if (true !== is_file($file)) {
            throw new \Exception('The file "'.$file.'" does not exist');
        }

        // a data file must only return its array: any output (e.g. stray
        // whitespace around the PHP tags) is held back and rejected
        $level = ob_get_level();
        ob_start();

        try {
            $result = F::load($file, []);
        } finally {
            $output = '';

            while (ob_get_level() > $level) {
                $output = (string) ob_get_clean().$output;
            }
        }

        if ('' !== $output) {
            throw new \LogicException('Disallowed output from file "'.$file.'", possible accidental whitespace?');
        }

        return (array) $result;
    }

    /**
     * Creates a PHP file with the given data.
     */
    public static function write(string $file, mixed $data = []): bool
    {
        $php = static::encode($data);
        $php = "<?php\n\nreturn {$php};";

        if (true === F::write($file, $php)) {
            F::invalidateOpcodeCache($file);

            return true;
        }

        return false; // @codeCoverageIgnore
    }
}
