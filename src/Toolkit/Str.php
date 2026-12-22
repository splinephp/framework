<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

use Doctrine\Inflector\InflectorFactory;
use IntlDateFormatter;
use Spline\Framework\Query\Query;

/**
 * @author    Bastian Allgeier <bastian@getkirby.com>
 * @author    Taylor Otwell <taylor@laravel.com>
 * @author    Maarten Thiebou
 *
 * @see      https://getkirby.com
 * @see      https://github.com/illuminate/support
 *
 * @copyright Bastian Allgeier GmbH
 * @copyright Taylor Otwell
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class Str
{
    /**
     * The cache of camel-cased words.
     */
    protected static array $camelCache = [];

    /**
     * The cache of studly-cased words.
     */
    protected static array $studlyCache = [];

    /**
     * Language translation table.
     */
    public static array $language = [];

    /**
     * Ascii translation table.
     */
    public static array $ascii = [
        '/°|₀/' => '0',
        '/¹|₁/' => '1',
        '/²|₂/' => '2',
        '/³|₃/' => '3',
        '/⁴|₄/' => '4',
        '/⁵|₅/' => '5',
        '/⁶|₆/' => '6',
        '/⁷|₇/' => '7',
        '/⁸|₈/' => '8',
        '/⁹|₉/' => '9',
        '/À|Á|Â|Ã|Å|Ǻ|Ā|Ă|Ą|Ǎ|Ä|A/' => 'A',
        '/à|á|â|ã|å|ǻ|ā|ă|ą|ǎ|ª|æ|ǽ|ä|a|а/' => 'a',
        '/Б/' => 'B',
        '/б/' => 'b',
        '/Ç|Ć|Ĉ|Ċ|Č|Ц/' => 'C',
        '/ç|ć|ĉ|ċ|č|ц/' => 'c',
        '/Ð|Ď|Đ/' => 'Dj',
        '/ð|ď|đ/' => 'dj',
        '/Д/' => 'D',
        '/д/' => 'd',
        '/È|É|Ê|Ë|Ē|Ĕ|Ė|Ę|Ě|Е|Ё|Э/' => 'E',
        '/è|é|ê|ë|ē|ĕ|ė|ę|ě|е|ё|э/' => 'e',
        '/Ф/' => 'F',
        '/ƒ|ф/' => 'f',
        '/Ĝ|Ğ|Ġ|Ģ|Г/' => 'G',
        '/ĝ|ğ|ġ|ģ|г/' => 'g',
        '/Ĥ|Ħ|Х/' => 'H',
        '/ĥ|ħ|х/' => 'h',
        '/Ì|Í|Î|Ï|Ĩ|Ī|Ĭ|Ǐ|Į|İ|И/' => 'I',
        '/ì|í|î|ï|ĩ|ī|ĭ|ǐ|į|ı|и|i̇/' => 'i',
        '/Ĵ|Й/' => 'J',
        '/ĵ|й/' => 'j',
        '/Ķ|К/' => 'K',
        '/ķ|к/' => 'k',
        '/Ĺ|Ļ|Ľ|Ŀ|Ł|Л/' => 'L',
        '/ĺ|ļ|ľ|ŀ|ł|л/' => 'l',
        '/М/' => 'M',
        '/м/' => 'm',
        '/Ñ|Ń|Ņ|Ň|Н/' => 'N',
        '/ñ|ń|ņ|ň|ŉ|н/' => 'n',
        '/Ò|Ó|Ô|Õ|Ō|Ŏ|Ǒ|Ő|Ơ|Ø|Ǿ|Ö|O/' => 'O',
        '/ò|ó|ô|õ|ō|ŏ|ǒ|ő|ơ|ø|ǿ|º|ö|o|о/' => 'o',
        '/П/' => 'P',
        '/п/' => 'p',
        '/Ŕ|Ŗ|Ř|Р/' => 'R',
        '/ŕ|ŗ|ř|р/' => 'r',
        '/Ś|Ŝ|Ş|Ș|Š|С/' => 'S',
        '/ś|ŝ|ş|ș|š|ſ|с/' => 's',
        '/Ţ|Ț|Ť|Ŧ|Т/' => 'T',
        '/ţ|ț|ť|ŧ|т/' => 't',
        '/Ù|Ú|Û|Ũ|Ū|Ŭ|Ů|Ű|Ų|Ư|Ǔ|Ǖ|Ǘ|Ǚ|Ǜ|У|Ü|U/' => 'U',
        '/ù|ú|û|ũ|ū|ŭ|ů|ű|ų|ư|ǔ|ǖ|ǘ|ǚ|ǜ|у|ü|u/' => 'u',
        '/В/' => 'V',
        '/в/' => 'v',
        '/Ý|Ÿ|Ŷ|Ы/' => 'Y',
        '/ý|ÿ|ŷ|ы/' => 'y',
        '/Ŵ/' => 'W',
        '/ŵ/' => 'w',
        '/Ź|Ż|Ž|З/' => 'Z',
        '/ź|ż|ž|з/' => 'z',
        '/Æ|Ǽ/' => 'AE',
        '/ß/' => 'ss',
        '/Ĳ/' => 'IJ',
        '/ĳ/' => 'ij',
        '/Œ/' => 'OE',
        '/Ч/' => 'Ch',
        '/ч/' => 'ch',
        '/Ю/' => 'Ju',
        '/ю/' => 'ju',
        '/Я/' => 'Ja',
        '/я/' => 'ja',
        '/Ш/' => 'Sh',
        '/ш/' => 'sh',
        '/Щ/' => 'Shch',
        '/щ/' => 'shch',
        '/Ж/' => 'Zh',
        '/ж/' => 'zh',
    ];

    public static array $regexSpecialChars = [
        '\\',
        '.',
        '+',
        '*',
        '?',
        '[',
        '^',
        ']',
        '$',
        '(',
        ')',
        '{',
        '}',
        '=',
        '!',
        '<',
        '>',
        '|',
        ':',
        '-',
        '/',
    ];

    /**
     * Default settings for class methods.
     */
    public static array $defaults = [
        'slug' => [
            'separator' => '-',
            'allowed' => 'a-z0-9',
        ],
    ];

    public static array $patterns = [
        'camelCase' => '/^[a-z]+(?:[A-Z][a-z]+)*$/',
        'snakeCase' => '/^[a-z]+(?:_[a-z]+)*$/',
    ];

    /**
     * Parse accepted values and their quality from an
     * accept string like an Accept or Accept-Language header.
     */
    public static function accepted(string $input): array
    {
        $items = [];

        // check each type in the Accept header
        foreach (static::split($input, ',') as $item) {
            $parts = static::split($item, ';');
            $value = A::first($parts); // $parts now only contains params
            $quality = 1;

            // skip items without a value, e.g. a lone `;`
            if (null === $value) {
                continue;
            }

            // check for the q param ("quality" of the type)
            foreach ($parts as $param) {
                $param = static::split($param, '=');
                if ('q' === A::get($param, 0) && isset($param[1])) {
                    $quality = $param[1];
                }
            }

            $items[$quality][] = $value;
        }

        // sort items by quality
        krsort($items);

        $result = [];

        foreach ($items as $quality => $values) {
            foreach ($values as $value) {
                $result[] = [
                    'quality' => $quality,
                    'value' => $value,
                ];
            }
        }

        return $result;
    }

    /**
     * Returns the rest of the string after the given character.
     *
     * @param non-empty-string $needle
     */
    public static function after(string $string, string $needle, bool $caseInsensitive = false): string
    {
        $position = static::position($string, $needle, $caseInsensitive);

        if (false === $position) {
            return '';
        }

        return static::substr($string, $position + static::length($needle));
    }

    /**
     * Convert a string to 7-bit ASCII.
     */
    public static function ascii(string $string, bool $language = true): string
    {
        static $ascii = null;
        static $strtr = [];

        if (true === $language) {
            $string = str_replace(
                array_keys(static::$language),
                array_values(static::$language),
                $string
            );
        }

        // fast-path: nothing to change if string is already 7-bit ASCII
        if (0 === preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $string)) {
            return $string;
        }

        // (re)build the flat strtr lookup map when static::$ascii changed
        if ($ascii !== static::$ascii) {
            $ascii = static::$ascii;
            $strtr = [];

            foreach ($ascii as $group => $replacement) {
                // accept both `a|b` and regex-delimited `/a|b/` keys
                $group = trim((string) $group, '/');

                foreach (explode('|', $group) as $char) {
                    if ('' !== $char) {
                        $strtr[$char] = $replacement;
                    }
                }
            }
        }

        $string = strtr($string, $strtr);

        return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $string) ?? '';
    }

    /**
     * Returns the beginning of a string before the given character.
     *
     * @param non-empty-string $needle
     */
    public static function before(string $string, string $needle, bool $caseInsensitive = false): string
    {
        $position = static::position($string, $needle, $caseInsensitive);

        if (false === $position) {
            return '';
        }

        return static::substr($string, 0, $position);
    }

    /**
     * Returns everything between two strings from the first occurrence of a given string.
     * An empty delimiter returns the string unchanged.
     */
    public static function between(string $string, string $start, string $end): string
    {
        if ('' === $start || '' === $end) {
            return $string;
        }

        return static::before(static::after($string, $start), $end);
    }

    public static function escapeRegex(string $string): string
    {
        foreach (self::$regexSpecialChars as $char) {
            $string = str_replace($char, '\\'.$char, $string);
        }

        return $string;
    }

    /**
     * Convert a value to camel case.
     */
    public static function camel(string $value): string
    {
        return static::$camelCache[$value] ?? (static::$camelCache[$value] = lcfirst(static::studly($value)));
    }

    public static function clean(string $string): string
    {
        // replace line breaks with spaces
        $string = str_replace(PHP_EOL, ' ', trim($string));

        // remove double spaces
        return preg_replace('![ ]{2,}!', ' ', $string) ?? $string;
    }

    /**
     * Checks if a str contains another string.
     */
    public static function contains(string $string, string $needle, bool $caseInsensitive = false): bool
    {
        return false !== call_user_func(true === $caseInsensitive ? 'stristr' : 'strstr', $string, $needle);
    }

    /**
     * Determine if a given string contains all array values.
     *
     * @param string[] $needles
     */
    public static function containsAll(string $string, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (!static::contains($string, $needle)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Converts a string to a different encoding.
     */
    public static function convert(
        string $string,
        string $targetEncoding,
        ?string $sourceEncoding = null,
    ): string {
        // detect the source encoding if not passed as third argument
        $sourceEncoding ??= static::encoding($string);

        // no need to convert if the target encoding is the same
        if (strtolower($sourceEncoding) === strtolower($targetEncoding)) {
            return $string;
        }

        $result = iconv($sourceEncoding, $targetEncoding, $string);

        return false !== $result ? $result : $string;
    }

    /**
     * Convert timestamp to date string
     * according to locale settings.
     *
     * @param 'date'|'intl'|null $handler Date handler, `null` for `date`
     *
     * @return ($format is null ? int : string|false)
     */
    public static function date(
        ?int $time = null,
        string|\IntlDateFormatter|null $format = null,
        ?string $handler = null,
    ): string|int|false {
        $time ??= time();

        if (true === is_null($format)) {
            return $time;
        }

        // $format is an IntlDateFormatter instance
        if ($format instanceof \IntlDateFormatter) {
            return $format->format($time);
        }

        if (null === $handler) {
            $handler = 'date';
        }

        // `intl` handler
        if ('intl' === $handler) {
            $datetime = new \DateTime();
            $datetime->setTimestamp($time);

            return \IntlDateFormatter::formatObject($datetime, $format);
        }

        return $handler($format, $time);
    }

    /**
     * Encode a string (used for email addresses).
     */
    public static function encode(string $string): string
    {
        $encoded = '';

        // pre-split into characters once
        foreach (mb_str_split($string, 1, 'UTF-8') as $char) {
            list(, $code) = unpack('N', mb_convert_encoding($char, 'UCS-4BE', 'UTF-8'));
            $encoded .= 1 === random_int(1, 2) ? '&#'.$code.';' : '&#x'.dechex($code).';';
        }

        return $encoded;
    }

    /**
     * Tries to detect the string encoding.
     *
     * @return non-empty-string
     */
    public static function encoding(string $string): string
    {
        return mb_detect_encoding($string, 'UTF-8, ISO-8859-1, windows-1251', true) ?: 'UTF-8';
    }

    /**
     * Context-aware output escaping (XSS protection).
     *
     * Delegates to {@see Escape}, which wraps laminas/laminas-escaper. Pick the
     * context that matches where the value is printed in the output:
     *
     *   Str::esc($value)            // HTML element text (default)
     *   Str::esc($value, 'attr')    // quoted HTML attribute value
     *   Str::esc($value, 'js')      // JavaScript string literal
     *   Str::esc($value, 'css')     // CSS value
     *   Str::esc($value, 'url')     // URL query component
     *
     * An unknown context throws, so a typo can never silently bypass escaping.
     *
     * @param string|int|float|\Stringable|null $string  The untrusted value
     * @param string                            $context One of: html, attr, js, css, url
     *
     * @throws \InvalidArgumentException on an unknown context
     */
    public static function esc(string|int|float|\Stringable|null $string, string $context = 'html'): string
    {
        $string = (string) $string;

        return match ($context) {
            'html' => Escape::html($string),
            'attr', 'html_attr', 'htmlAttr' => Escape::attr($string),
            'js' => Escape::js($string),
            'css' => Escape::css($string),
            'url' => Escape::url($string),
            default => throw new \InvalidArgumentException(sprintf('Unknown escaping context "%s"; use one of: html, attr, js, css, url.', $context)),
        };
    }

    /**
     * Checks if a string ends with the passed needle.
     */
    public static function endsWith(string $string, string $needle, bool $caseInsensitive = false): bool
    {
        if ('' === $needle) {
            return true;
        }

        if (false === $caseInsensitive) {
            return str_ends_with($string, $needle);
        }

        $probe = static::lower(static::substr($string, -static::length($needle)));
        $needle = static::lower($needle);

        return $needle === $probe;
    }

    /**
     * Creates an excerpt of a string
     * It removes all html tags first and then cuts the string
     * according to the specified number of chars.
     *
     * @param string $string The string to be shortened
     * @param int    $chars  The final number of characters the string should have
     * @param bool   $strip  True: remove the HTML tags from the string first
     * @param string $rep    The element, which should be added if the string is too long. Ellipsis is the default.
     *
     * @return string The shortened string
     */
    public static function excerpt(string $string, int $chars = 140, bool $strip = true, string $rep = ' …'): string
    {
        if (true === $strip) {
            // ensure that opening tags are preceded by a space, so that
            // when tags are skipped we can be sure that words stay separate
            // but only if there's a word character directly before it
            $string = preg_replace('#(\w)<([^/][^>]*)>#', '${1} <${2}>', $string);

            // add space after closing tag if there's a word character directly after it
            $string = preg_replace('#</([^>]+)>(\w)#', '</${1}> ${2}', $string);

            // in strip mode, we always return plain text
            $string = strip_tags($string);
        }

        // replace line breaks with spaces
        $string = str_replace(PHP_EOL, ' ', trim($string));

        // remove double spaces
        $string = preg_replace('![ ]{2,}!', ' ', $string);

        if (0 === $chars) {
            return $string;
        }

        if (static::length($string) <= $chars) {
            return $string;
        }

        return static::substr($string, 0, mb_strrpos(static::substr($string, 0, $chars), ' ')).$rep;
    }

    /**
     * Convert the value to a float with a decimal
     * point, no matter what the locale setting is.
     */
    public static function float(
        string|int|float|null $value = null,
    ): string {
        // make sure $value is not null
        $value ??= '';

        // turn the value into a string with a decimal point
        $value = str_replace(',', '.', (string) $value);

        // Convert exponential to decimal, 1e-8 as 0.00000001. `%F`, not `%f`:
        // `%f` follows the locale, and a comma would hide the decimals below.
        if (str_contains(strtolower($value), 'e')) {
            $value = rtrim(sprintf('%.16F', (float) $value), '0');
        }

        $decimal = strrchr($value, '.');
        $decimal = match ($decimal) {
            false => 0,
            default => strlen($decimal) - 1,
        };

        return number_format((float) $value, $decimal, '.', '');
    }

    /**
     * Returns the rest of the string starting from the given character.
     *
     * @param non-empty-string $needle
     */
    public static function from(string $string, string $needle, bool $caseInsensitive = false): string
    {
        $position = static::position($string, $needle, $caseInsensitive);

        if (false === $position) {
            return '';
        }

        return static::substr($string, $position);
    }

    public static function getType($string): string
    {
        return match (true) {
            is_numeric($string) && (int) $string == $string => 'int',
            is_numeric($string) => 'float',
            'true' == $string || 'false' == $string => 'bool',
            'null' == $string => 'null',
            default => 'string',
        };
    }

    /**
     * Adds `-1` to a string or increments the ending number to allow `-2`, `-3`, etc.
     *
     * @param string $string The string to increment
     * @param int    $first  Starting number
     *
     * @return non-empty-string
     */
    public static function increment(string $string, string $separator = '-', int $first = 1): string
    {
        preg_match('/(.+)'.preg_quote($separator, '/').'([0-9]+)$/', $string, $matches);

        if (true === isset($matches[2])) {
            // increment the existing ending number
            return $matches[1].$separator.((int) $matches[2] + 1);
        }

        // append a new ending number
        return $string.$separator.$first;
    }

    /**
     * Convert a string to kebab case.
     */
    public static function kebab(?string $value = null): string
    {
        return static::snake($value, '-');
    }

    /**
     * Converts keys or ids into human-readable labels by
     * normalizing punctuation, splitting camel- or kebab-case,
     * and title-casing the result.
     *
     * Example: `workEmailAddress` will turn into `Work email address`
     */
    public static function label(string $value): string
    {
        $value = str_replace(['_', '-', '.'], ' ', $value);

        // add a space before every uppercase character by matching
        // all characters that are not Unicode lowercase or numbers
        $value = preg_replace_callback('/[^\p{Ll}\p{Nd}]/u', static fn (array $match): string => ' '.$match[0], $value) ?? $value;

        // add a space before every first number
        $value = preg_replace('/([^\d])(\d)/', '$1 $2', $value) ?? $value;

        $value = preg_replace('/[\s]{2,}+/', ' ', $value) ?? $value;
        $value = trim($value);
        $value = static::lower($value);

        return static::ucfirst($value);
    }

    /**
     * Return the length of the given string.
     *
     * @return non-negative-int
     */
    public static function length(string $string): int
    {
        return mb_strlen($string, 'UTF-8');
    }

    /**
     * Convert the given string to lower-case.
     */
    public static function lower(string $string): string
    {
        return mb_strtolower($string, 'UTF-8');
    }

    /**
     * Safe ltrim alternative.
     */
    public static function ltrim(string $string, string $trim = ' '): string
    {
        return preg_replace('!^('.preg_quote($trim).')+!', '', $string);
    }

    /**
     * Match string against a regular expression and return matches.
     *
     * @param string                                                   $string  The string to match
     * @param string                                                   $pattern The regular expression
     * @param int-mask<0, PREG_OFFSET_CAPTURE, PREG_UNMATCHED_AS_NULL> $flags   Optional flags for PHP `preg_match()`
     * @param int                                                      $offset  Positional offset in the string to start the search
     *
     * @return ($flags is 0 ? non-empty-array<string|int, string> : non-empty-array<string|int, mixed>)|null
     */
    public static function match(string $string, string $pattern, int $flags = 0, int $offset = 0): ?array
    {
        /** @var 0|256|512|768 $flags */
        $result = preg_match($pattern, $string, $matches, $flags, $offset);

        return (1 === $result) ? $matches : null;
    }

    /**
     * Check whether a string matches a regular expression.
     *
     * @param string                                                   $string  The string to match
     * @param string                                                   $pattern The regular expression
     * @param int-mask<0, PREG_OFFSET_CAPTURE, PREG_UNMATCHED_AS_NULL> $flags   Optional flags for PHP `preg_match()`
     * @param int                                                      $offset  Positional offset in the string to start the search
     *
     * @return bool True if the string matches the pattern
     */
    public static function matches(string $string, string $pattern, int $flags = 0, int $offset = 0): bool
    {
        /* @var 0|256|512|768 $flags */
        return null !== static::match($string, $pattern, $flags, $offset);
    }

    /**
     * Match string against a regular expression and return all matches.
     *
     * @param string $string  The string to match
     * @param string $pattern The regular expression
     * @param int    $flags   Optional flags for PHP `preg_match_all()`
     * @param int    $offset  Positional offset in the string to start the search
     *
     * @return ($flags is 0 ? non-empty-array<string|int, non-empty-list<string>> : non-empty-array<string|int, mixed>)|null
     */
    public static function matchAll(string $string, string $pattern, int $flags = 0, int $offset = 0): ?array
    {
        $result = preg_match_all($pattern, $string, $matches, $flags, $offset);

        return ($result > 0) ? $matches : null;
    }

    /**
     * Get a character pool with various possible combinations.
     *
     * @param string|array<string> $type
     *
     * @return ($array is true ? list<string> : string)
     */
    public static function pool(string|array $type, bool $array = true): string|array
    {
        $pool = [];

        if (true === is_array($type)) {
            foreach ($type as $t) {
                $pool = array_merge($pool, static::pool($t));
            }
        } else {
            $pool = match (strtolower($type)) {
                'alphalower' => range('a', 'z'),
                'alphaupper' => range('A', 'Z'),
                'alpha' => static::pool(['alphaLower', 'alphaUpper']),
                'num' => str_split('0123456789'),
                'alphanum' => static::pool(['alpha', 'num']),
                'special' => str_split('!@#$%^&*()-_=+'),
                default => $pool,
            };
        }

        return $array ? $pool : implode('', $pool);
    }

    /**
     * Returns the position of a needle in a string
     * if it can be found.
     *
     * @return non-negative-int|false
     */
    public static function position(string $string, string $needle, bool $caseInsensitive = false): bool|int
    {
        if (true === $caseInsensitive) {
            $string = static::lower($string);
            $needle = static::lower($needle);
        }

        return mb_strpos($string, $needle, 0, 'UTF-8');
    }

    /**
     * Runs a string query.
     * Check out the Query class for more information.
     */
    public static function query(string $query, array $data = [])
    {
        return Query::factory($query)->resolve($data);
    }

    /**
     * Generates a random string that may be used for cryptographic purposes.
     *
     * @param int|null $length The length of the random string
     * @param string   $type   Pool type (type of allowed characters)
     *
     * @return string
     *
     * @throws \Exception
     */
    public static function random(?int $length = null, string $type = 'alphaNum'): false|string
    {
        if (null === $length) {
            $length = random_int(5, 10);
        }

        $pool = static::pool($type, false);

        // catch invalid pools
        if (!$pool) {
            return false;
        }

        // Draw each character uniformly from the pool with a CSPRNG. Every
        // character in the pool can appear, including the special ones.
        $chars = str_split($pool);
        $max = count($chars) - 1;
        $result = '';

        for ($i = 0; $i < $length; ++$i) {
            $result .= $chars[random_int(0, $max)];
        }

        return $result;
    }

    /**
     * Remove any occurrence of the given string in the subject.
     *
     * @param string|array<string> $search
     */
    public static function remove(array|string $search, string $subject, bool $caseSensitive = true): string
    {
        return $caseSensitive
            ? str_replace($search, '', $subject)
            : str_ireplace($search, '', $subject);
    }

    /**
     * Replace the given value in the given string.
     *
     * @param string|string[] $search
     * @param string|string[] $replace \
     * @param string|string[] $subject
     */
    public static function replace(array|string $search, array|string $replace, array|string $subject): array|string
    {
        return str_replace($search, $replace, $subject);
    }

    /**
     * Reverse the given string.
     */
    public static function reverse(string $value): string
    {
        return implode('', array_reverse(mb_str_split($value)));
    }

    /**
     * Generates a replacement array out of dynamic input data
     * Used for Str::replace().
     *
     * @param array|string $search  Value being searched for (needle)
     * @param array|string $replace Value to replace matches with
     * @param int|array    $limit   Maximum possible replacements for each search value;
     *                              multiple limits for each search value are supported;
     *                              defaults to no limit
     *
     * @return list<array{search: string, replace: string, limit: int}>
     *
     * @throws \Exception
     */
    public static function replacements(array|string $search, array|string $replace, int|array $limit): array
    {
        $replacements = [];

        if (true === is_array($search) && true === is_array($replace)) {
            foreach ($search as $i => $s) {
                // replace with an empty string if no replacement string was defined for this index;
                // behavior is identical to the official PHP str_replace()
                $r = $replace[$i] ?? '';

                if (true === is_array($limit)) {
                    // don't apply a limit if no limit was defined for this index
                    $l = $limit[$i] ?? -1;
                } else {
                    $l = $limit;
                }

                $replacements[] = ['search' => $s, 'replace' => $r, 'limit' => $l];
            }
        } elseif (true === is_array($search)) {
            foreach ($search as $i => $s) {
                if (true === is_array($limit)) {
                    // don't apply a limit if no limit was defined for this index
                    $l = $limit[$i] ?? -1;
                } else {
                    $l = $limit;
                }

                $replacements[] = ['search' => $s, 'replace' => $replace, 'limit' => $l];
            }
        } elseif (true === is_string($replace) && true === is_int($limit)) {
            $replacements[] = compact('search', 'replace', 'limit');
        } else {
            throw new \RuntimeException('Invalid combination of $search, $replace and $limit params.');
        }

        return $replacements;
    }

    /**
     * Takes a replacement array and processes the replacements
     * Used for Str::replace().
     *
     * @param string                                                   $string       String being replaced on (haystack)
     * @param list<array{search: string, replace: string, limit: int}> $replacements Replacement array from Str::replacements()
     *
     * @return string String with replaced values
     *
     * @throws \Exception
     */
    public static function replaceReplacements(string $string, array $replacements): string
    {
        // replace in the order of the replacements
        // behavior is identical to the official PHP str_replace()
        foreach ($replacements as $replacement) {
            if (false === is_int($replacement['limit'])) {
                throw new \RuntimeException('Invalid limit "'.$replacement['limit'].'".');
            }

            if (-1 === $replacement['limit']) {
                // no limit, we don't need our special replacement routine
                $string = str_replace($replacement['search'], $replacement['replace'], $string);
            } elseif ($replacement['limit'] > 0) {
                // limit given, only replace for $replacement['limit'] times per replacement
                $position = -1;

                for ($i = 0; $i < $replacement['limit']; ++$i) {
                    $position = strpos($string, $replacement['search'], $position + 1);

                    if (true === is_int($position)) {
                        $string = substr_replace($string, $replacement['replace'], $position, strlen($replacement['search']));
                        // adapt $pos to the now changed offset
                        $position = $position + strlen($replacement['replace']) - strlen($replacement['search']);
                    } else {
                        // no more match in the string
                        break;
                    }
                }
            }
        }

        return $string;
    }

    /**
     * Safe rtrim alternative.
     */
    public static function rtrim(string $string, string $trim = ' '): string
    {
        return preg_replace('!('.preg_quote($trim).')+$!', '', $string);
    }

    /**
     * Shortens a string and adds an ellipsis if the string is too long.
     *
     * <code>
     *
     * echo Str::short('This is a very, very, very long string', 10);
     * // output: This is a…
     *
     * echo Str::short('This is a very, very, very long string', 10, '####');
     * // output: This i####
     *
     * </code>
     *
     * @param string $string   |null $string $string The string to be shortened
     * @param int    $length   The final number of characters the
     *                         string should have
     * @param string $appendix The element, which should be added if the
     *                         string is too long. Ellipsis is the default.
     *
     * @return string The shortened string
     */
    public static function short(string $string, int $length = 0, string $appendix = '…'): string
    {
        if (0 === $length) {
            return $string;
        }

        if (static::length($string) <= $length) {
            return $string;
        }

        return static::substr($string, 0, $length).$appendix;
    }

    /**
     * Convert a string to a safe version to be used in a URL.
     *
     * @param string      $string    The unsafe string
     * @param string|null $separator to be used instead of space and
     *                               other non-word characters
     * @param string|null $allowed   List of all allowed characters (regex)
     * @param int         $maxlength The maximum length of the slug
     * @param bool        $language  Whether to apply the language-specific rules
     *
     * @return string The safe string
     */
    public static function slug(string $string, ?string $separator = null, ?string $allowed = null, int $maxlength = 128, bool $language = true): string
    {
        $separator ??= static::$defaults['slug']['separator'];
        $allowed ??= static::$defaults['slug']['allowed'];

        $string = trim($string);
        $string = static::lower($string);
        $string = static::ascii($string, $language);

        // replace spaces with simple dashes
        $string = preg_replace('![^'.$allowed.']!i', $separator, $string);

        if ('' != $separator) {
            // remove double separators
            $string = preg_replace('!['.preg_quote($separator).']{2,}!', $separator, $string);
        }

        // replace slashes with dashes
        $string = str_replace('/', $separator, $string);

        // trim leading non-word-chars
        $string = preg_replace('!^[^a-z0-9]+!', '', $string);

        // cut the string after the given maxlength
        $string = static::short($string, $maxlength, '');

        // trim trailing non-word-chars after the cut,
        // so that it can't leave a trailing separator
        return preg_replace('![^a-z0-9]+$!', '', $string) ?? $string;
    }

    /**
     * Calculates the similarity between two strings with multibyte support.
     *
     * @param bool $caseInsensitive If `true`, strings are compared case-insensitively
     *
     * @return array{matches: non-negative-int, percent: float}
     *
     * @copyright Original Copyright (c) 2017, Antal Áron
     * @license https://github.com/antalaron/mb-similar-text/blob/master/LICENSE MIT License
     * @author Based on the work of Antal Áron
     */
    public static function similarity(string $first, string $second, bool $caseInsensitive = false): array
    {
        if (true === $caseInsensitive) {
            $first = static::lower($first);
            $second = static::lower($second);
        }

        if ($first === $second) {
            $length = static::length($first);

            return [
                'matches' => $length,
                'percent' => $length > 0 ? 100.0 : 0.0,
            ];
        }

        // ASCII fast path: native similar_text() is bit-identical to the
        // recursive scan below for inputs without multibyte characters
        if (true === mb_check_encoding($first, 'ASCII') && true === mb_check_encoding($second, 'ASCII')) {
            $matches = similar_text($first, $second, $percent);

            return compact('matches', 'percent');
        }

        // split once up front so we can recursively compare characters
        return static::similarityFromChars(
            mb_str_split($first, 1, 'UTF-8'),
            mb_str_split($second, 1, 'UTF-8')
        );
    }

    /**
     * Calculates the similarity between two character arrays.
     *
     * @param list<string> $first
     * @param list<string> $second
     *
     * @return array{matches: non-negative-int, percent: float}
     */
    protected static function similarityFromChars(array $first, array $second): array
    {
        $matches = 0;
        $percent = 0.0;
        $len1 = count($first);
        $len2 = count($second);

        if ($len1 + $len2 > 0) {
            $pos1 = $pos2 = $max = 0;

            // find the longest common substring by checking every
            // (p, q) start pair and extending forward while chars match
            for ($p = 0; $p < $len1; ++$p) {
                for ($q = 0; $q < $len2; ++$q) {
                    for (
                        $l = 0;
                        ($p + $l < $len1) && ($q + $l < $len2)
                        && $first[$p + $l] === $second[$q + $l];
                        ++$l
                    ) {
                        // nothing to do
                    }

                    if ($l > $max) {
                        $max = $l;
                        $pos1 = $p;
                        $pos2 = $q;
                    }
                }
            }

            $matches = $max;

            if ($matches) {
                // recurse on the segments left of the longest match
                if ($pos1 && $pos2) {
                    $similarity = static::similarityFromChars(
                        array_slice($first, 0, $pos1),
                        array_slice($second, 0, $pos2)
                    );
                    $matches += $similarity['matches'];
                }

                // recurse on the segments right of the longest match
                if (($pos1 + $max < $len1) && ($pos2 + $max < $len2)) {
                    $similarity = static::similarityFromChars(
                        array_slice($first, $pos1 + $max),
                        array_slice($second, $pos2 + $max)
                    );
                    $matches += $similarity['matches'];
                }
            }

            $percent = ($matches * 200.0) / ($len1 + $len2);
        }

        return compact('matches', 'percent');
    }

    /**
     * Convert a string to snake case.
     */
    public static function snake(string $value, string $delimiter = '_'): string
    {
        if (!ctype_lower($value)) {
            $value = preg_replace('/\s+/u', '', ucwords($value));
            $value = static::lower(preg_replace('/(.)(?=[A-Z])/u', '$1'.$delimiter, $value));
        }

        return $value;
    }

    /**
     * Better alternative for explode()
     * It takes care of removing empty values
     * and it has a built-in way to skip values
     * which are too short.
     *
     * @param string $string    The string to split
     * @param string $separator The string to split by
     * @param int    $length    the min length of values
     *
     * @return array An array of found values
     */
    public static function split(string $string, string $separator = ',', int $length = 1): array
    {
        $parts = explode($separator, $string);
        $out = [];

        foreach ($parts as $p) {
            $p = trim($p);
            if (static::length($p) > 0 && static::length($p) >= $length) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /**
     * Split a string by a regular expression.
     *
     * @param string $string  the string to split
     * @param string $pattern the regular expression pattern to split the string by
     * @param int    $limit   [optional] If specified, the maximum number of splits to perform
     * @param int    $flags   [optional] A bitwise combination of flags that change the behavior of the function
     *
     * @return array an array containing the split string or null
     */
    public static function pregSplit(string $string, string $pattern, int $limit = -1, int $flags = 1): ?array
    {
        $result = preg_split($pattern, $string, $limit, $flags);
        if (false === $result) {
            return null;
        }

        return empty($result) ? null : $result;
    }

    /**
     * Checks if a string starts with the passed needle.
     */
    public static function startsWith(string $string, string $needle, bool $caseInsensitive = false): bool
    {
        if ('' === $needle) {
            return true;
        }

        if (false === $caseInsensitive) {
            return str_starts_with($string, $needle);
        }

        $probe = static::lower(static::substr($string, 0, static::length($needle)));
        $needle = static::lower($needle);

        return $needle === $probe;
    }

    /**
     * Convert a value to studly caps case.
     */
    public static function studly(string $value, string $gap = ''): string
    {
        $key = $value;

        if (isset(static::$studlyCache[$key])) {
            return static::$studlyCache[$key];
        }

        $value = ucwords(str_replace(['-', '_'], ' ', $value));

        return static::$studlyCache[$key] = str_replace(' ', $gap, $value);
    }

    /**
     * Returns the portion of the string specified by the start and length parameters.
     */
    public static function substr(string $string, int $start = 0, ?int $length = null): string
    {
        return mb_substr($string, $start, $length, 'UTF-8');
    }

    /**
     * Replaces placeholders in string with values from the data array.
     *
     * <code>
     *
     * echo Str::template('From {{ b }} to {{ a }}', ['a' => 'there', 'b' => 'here']);
     * // output: From here to there
     *
     * </code>
     *
     * @param string $string  |null $string The string with placeholders
     * @param array  $data    Associative array with placeholders as
     *                        keys and replacements as values.
     *                        Supports query syntax.
     * @param array  $options An options array that contains:
     *                        - fallback: if a token does not have any matches
     *                        - callback: to handle each matching result; receives the
     *                        result as a string, the query, the data and the raw result
     *                        - start: start placeholder
     *                        - end: end placeholder
     *
     * @return string The filled-in string
     */
    public static function template(
        string $string,
        array $data = [],
        array $options = [],
    ): string {
        $start = $options['start'] ?? '{{1,2}';
        $end = $options['end'] ?? '}{1,2}';
        $fallback = $options['fallback'] ?? null;
        $callback = $options['callback'] ?? null;

        if (false === $callback instanceof \Closure) {
            $callback = null;
        }

        return preg_replace_callback(
            '!'.$start.'(.*?)'.$end.'!',
            static function (array $match) use ($data, $fallback, $callback) {
                $query = trim($match[1]);

                // empty placeholders like `{}` are no queries
                if ('' === $query) {
                    return $match[0];
                }

                try {
                    $result = Query::factory($query)->resolve($data);
                } catch (\Throwable) {
                    $result = null;
                }

                // if we don't have a result, use the fallback if given
                $result ??= $fallback;

                // callback on result if given, with the raw result
                // on top, so that values that look the same once
                // cast to a string can still be told apart
                if (null !== $callback) {
                    $callback = $callback((string) $result, $query, $data, $result);

                    if (null !== $result || '' !== $callback) {
                        // the empty string came just from string casting,
                        // keep the null value and ignore the callback result
                        $result = $callback;
                    }
                }

                // without a result, keep the original placeholder
                return $result ?? $match[0];
            },
            $string
        );
    }

    /**
     * Convert the given string to title case.
     */
    public static function title(string $value): string
    {
        return mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Converts a filesize string with shortcuts
     * like M, G or K to an integer value.
     * Fractional sizes are supported (e.g. `1.5G` returns 1.5 GiB).
     */
    public static function toBytes(string $size): int
    {
        $size = trim($size);
        $last = strtolower($size[strlen($size) - 1] ?? '');
        $size = (float) $size;

        $size *= match ($last) {
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
            default => 1,
        };

        return (int) $size;
    }

    /**
     * Convert the string to the given type.
     */
    public static function toType(string $string, mixed $type = null): mixed
    {
        if (null === $type) {
            $type = self::getType($string);
        }

        if (false === is_string($type)) {
            $type = gettype($type);
        }

        return match ($type) {
            'array' => (array) $string,
            'bool', 'boolean' => filter_var($string, FILTER_VALIDATE_BOOLEAN),
            'double', 'float' => (float) $string,
            'int', 'integer' => (int) $string,
            default => $string,
        };
    }

    /**
     * Safe trim alternative.
     */
    public static function trim(string $string, string $trim = ' '): string
    {
        return static::rtrim(static::ltrim($string, $trim), $trim);
    }

    /**
     * A UTF-8 safe version of ucfirst().
     */
    public static function ucfirst(string $string): string
    {
        return static::upper(static::substr($string, 0, 1)).static::lower(static::substr($string, 1));
    }

    /**
     * A UTF-8 safe version of ucwords().
     */
    public static function ucwords(string $string): string
    {
        return mb_convert_case($string, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Removes all html tags and encoded chars from a string.
     *
     * <code>
     *
     * echo Str::unhtml('some &uuml;ber <em>crazy</em> stuff');
     * // output: some über crazy stuff
     *
     * </code>
     *
     * @return string The html string
     */
    public static function unhtml(string $string): string
    {
        return Html::decode($string);
    }

    /**
     * Returns the beginning of a string until the given character.
     *
     * @param non-empty-string $needle
     */
    public static function until(string $string, string $needle, bool $caseInsensitive = false): string
    {
        $position = static::position($string, $needle, $caseInsensitive);

        if (false === $position) {
            return '';
        }

        return static::substr($string, 0, $position + static::length($needle));
    }

    /**
     * Convert the given string to upper-case.
     */
    public static function upper(string $string): string
    {
        return mb_strtoupper($string, 'UTF-8');
    }

    /**
     * Get the number of words a string contains.
     */
    public static function wordCount(string $string): int
    {
        return str_word_count($string);
    }

    /**
     * Limit the number of words in a string.
     */
    public static function words(string $value, int $words = 100, string $end = '...'): string
    {
        preg_match('/^\s*+(?:\S++\s*+){1,'.$words.'}/u', $value, $matches);

        if (!isset($matches[0]) || static::length($value) === static::length($matches[0])) {
            return $value;
        }

        return rtrim($matches[0]).$end;
    }

    /**
     * The widont function makes sure that there are no
     * typographical widows at the end of a paragraph –
     * that's a single word in the last line.
     */
    public static function widont(string $string): string
    {
        // Replace space between last word and punctuation
        $string = preg_replace_callback('|(\S)\s(\S?)$|u', static function ($matches) {
            return $matches[1].'&nbsp;'.$matches[2];
        }, $string);

        // Replace space between last two words
        return preg_replace_callback('|(\s)(?=\S*$)(\S+)|u', static function ($matches) {
            if (static::contains($matches[2], '-')) {
                $matches[2] = str_replace('-', '&#8209;', $matches[2]);
            }

            return '&nbsp;'.$matches[2];
        }, $string);
    }

    /**
     * Convert a string to its singular form.
     *
     * @param string $value The string to singularize
     *
     * @return string The singular form
     */
    public static function singular(string $value): string
    {
        $inflector = InflectorFactory::create()->build();

        return $inflector->singularize($value);
    }

    /**
     * Convert a string to its plural form.
     *
     * @param string $value The string to pluralize
     *
     * @return string The plural form
     */
    public static function plural(string $value): string
    {
        $inflector = InflectorFactory::create()->build();

        return $inflector->pluralize($value);
    }

    /**
     * Creates a compliant v4 UUID.
     *
     * @return non-empty-string
     */
    public static function uuid(): string
    {
        $uuid = bin2hex(random_bytes(16));

        return sprintf(
            '%08s-%04s-4%03s-%04x-%012s',
            // 32 bits for "time_low"
            substr($uuid, 0, 8),
            // 16 bits for "time_mid"
            substr($uuid, 8, 4),
            // 16 bits for "time_hi_and_version",
            // four most significant bits holds version number 4
            substr($uuid, 13, 3),
            // 16 bits:
            // * 8 bits for "clk_seq_hi_res",
            // * 8 bits for "clk_seq_low",
            // two most significant bits holds zero and one for variant DCE1.1
            hexdec(substr($uuid, 16, 4)) & 0x3FFF | 0x8000,
            // 48 bits for "node"
            substr($uuid, 20, 12)
        );
    }
}
