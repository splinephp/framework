<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

/**
 * The `A` class provides a set of handy methods
 * to simplify array handling and make it more
 * consistent. The class contains methods for
 * fetching elements from arrays, merging and
 * sorting or shuffling arrays.
 *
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
class A
{
    public const int MERGE_OVERWRITE = 0;
    public const int MERGE_APPEND = 1;
    public const int MERGE_REPLACE = 2;

    /**
     * Appends the given array.
     */
    public static function append(array $array, array $append): array
    {
        return static::merge($array, $append, self::MERGE_APPEND);
    }

    /**
     * Recursively loops through the array and
     * resolves any item defined as `Closure`,
     * applying the passed parameters.
     *
     * @param mixed ...$args Parameters to pass to the closures
     */
    public static function apply(array $array, mixed ...$args): array
    {
        array_walk_recursive($array, static function (&$item) use ($args) {
            if ($item instanceof \Closure) {
                $item = $item(...$args);
            }
        });

        return $array;
    }

    /**
     * Returns the average value of an array.
     *
     * @param array<int|float|numeric-string> $array    The source array
     * @param int                             $decimals The number of decimals to return
     *
     * @return float|null The average value, or null for an empty array
     */
    public static function average(array $array, int $decimals = 0): ?float
    {
        if (true === empty($array)) {
            return null;
        }

        return round(array_sum($array) / count($array), $decimals);
    }

    /**
     * Counts the number of elements in an array.
     *
     * @return non-negative-int
     */
    public static function count(array $array): int
    {
        return count($array);
    }

    /**
     * Return array entries that contain the needle.
     */
    public static function contains(string $needle, array $haystack): ?array
    {
        $escapedNeedle = Str::escapeRegex($needle);
        $result = preg_grep("/{$escapedNeedle}/i", $haystack);

        return $result ? array_values($result) : null;
    }

    /**
     * Cross join the given arrays, returning all possible permutations.
     *
     * @param array ...$arrays
     */
    public static function crossJoin(...$arrays): array
    {
        $results = [[]];
        foreach ($arrays as $index => $array) {
            $append = [];
            foreach ($results as $product) {
                foreach ($array as $item) {
                    $product[$index] = $item;
                    $append[] = $product;
                }
            }
            $results = $append;
        }

        return $results;
    }

    /**
     * Find duplicates.
     */
    public static function duplicates(array $array): array
    {
        return array_unique(array_diff_assoc($array, array_unique($array)));
    }

    /**
     * Divide an array into two arrays. One with keys and the other with values.
     */
    public static function divide(array $array): array
    {
        return [array_keys($array), array_values($array)];
    }

    /**
     * Flatten a multi-dimensional associative array with dots.
     */
    public static function dot(array $array, string $prepend = ''): array
    {
        $results = [];
        foreach ($array as $key => $value) {
            if (is_array($value) && !empty($value)) {
                $results = array_merge($results, static::dot($value, $prepend.$key.'.'));
            } else {
                $results[$prepend.$key] = $value;
            }
        }

        return $results;
    }

    /**
     * Return array entries that end with the needle.
     */
    public static function endsWith(string $needle, array $haystack): ?array
    {
        $escapedNeedle = Str::escapeRegex($needle);

        return preg_grep("/{$escapedNeedle}$/i", $haystack);
    }

    /**
     * Merges arrays recursively.
     *
     * @param array ...$arrays
     */
    public static function extend(...$arrays): array
    {
        return array_merge_recursive(...$arrays);
    }

    /**
     * Fills an array up with additional elements to certain amount.
     *
     * @param array        $array The source array
     * @param int          $limit the number of elements the array should
     *                            contain after filling it up
     * @param mixed|string $fill  The element, which should be used to
     *                            fill the array. If it's a callable (but no
     *                            string), it will be called with the current index
     *
     * @return array The filled-up result array
     */
    public static function fill(array $array, int $limit, mixed $fill = 'placeholder'): array
    {
        // a string is never invoked, so values like 'date' or 'system'
        // are used as fill values instead of being called as functions
        $callable = false === is_string($fill) && true === is_callable($fill);

        for ($x = count($array); $x < $limit; ++$x) {
            $array[] = true === $callable ? $fill($x) : $fill;
        }

        return $array;
    }

    /**
     * Filter the array using the given callback
     * using both value and key.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue>                     $array
     * @param callable(TValue $value, TKey $key):bool $callback
     *
     * @return array<TKey, TValue>
     */
    public static function filter(array $array, callable $callback): array
    {
        return array_filter($array, $callback, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Returns the first element of an array.
     *
     * @template T
     *
     * @param array<T> $array The source array
     *
     * @return T|null The first element
     */
    public static function first(array $array): mixed
    {
        return array_shift($array);
    }

    /**
     * Inverts the given array into a multimap of value => keys.
     * Values may be scalar (a single key) or arrays (each element
     * becomes its own key in the result). Unlike PHP's array_flip(),
     * duplicate values are preserved: every original key that maps
     * to the same value ends up in the resulting list.
     *
     * <code>
     * A::flip([
     *   'apple'      => ['red', 'green'],
     *   'strawberry' => 'red',
     *   'banana'     => 'yellow',
     * ]);
     * // result: [
     * //   'red'    => ['apple', 'strawberry'],
     * //   'green'  => ['apple'],
     * //   'yellow' => ['banana'],
     * // ]
     * </code>
     *
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $array
     *
     * @return array<array-key, non-empty-list<TKey>>
     */
    public static function flip(array $array): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            foreach (static::wrap($value) as $v) {
                $result[$v][] = $key;
            }
        }

        return $result;
    }

    /**
     * Gets an element of an array by key.
     *
     * @param array      $array   The source array
     * @param mixed      $key     The key to look for
     * @param mixed|null $default Optional default value, which should be
     *                            returned if no element has been found
     */
    public static function get(array $array, mixed $key, mixed $default = null): mixed
    {
        // return the entire array if the key is null
        if (null === $key) {
            return $array;
        }

        // get an array of keys
        if (true === is_array($key)) {
            $result = [];
            foreach ($key as $k) {
                $result[$k] = static::get($array, $k, $default);
            }

            return $result;
        }

        if (true === isset($array[$key])) {
            return $array[$key];
        }

        // extract data from nested array structures using the dot notation;
        // only string keys can use it (an int key would throw a TypeError
        // in str_contains() under strict types)
        if (true === is_string($key) && true === str_contains($key, '.')) {
            $keys = explode('.', $key);
            $firstKey = array_shift($keys);

            // prefer the longest dotted prefix key if it exists
            // (e.g. namespaced keys like `vendor.plugin`)
            for ($i = count($keys); $i > 0; --$i) {
                $prefix = $firstKey.'.'.implode('.', array_slice($keys, 0, $i));

                if (true === isset($array[$prefix]) && true === is_array($array[$prefix])) {
                    return static::get($array[$prefix], implode('.', array_slice($keys, $i)), $default);
                }
            }

            // if the input array also uses dot notation, try to find a subset of the $keys
            if (false === isset($array[$firstKey])) {
                $currentKey = $firstKey;

                while ($innerKey = array_shift($keys)) {
                    $currentKey .= '.'.$innerKey;

                    // the element needs to exist and also needs to be an array; otherwise
                    // we cannot find the remaining keys within it (invalid array structure)
                    if (true === isset($array[$currentKey]) && true === is_array($array[$currentKey])) {
                        // $keys only holds the remaining keys that have not been shifted off yet
                        return static::get($array[$currentKey], implode('.', $keys), $default);
                    }
                }

                // searching through the full chain of keys wasn't successful
                return $default;
            }

            // if the input array uses a completely nested structure,
            // recursively progress layer by layer
            if (true === is_array($array[$firstKey])) {
                return static::get($array[$firstKey], implode('.', $keys), $default);
            }

            // the $firstKey element was found, but isn't an array, so we cannot
            // find the remaining keys within it (invalid array structure)
            return $default;
        }

        return $default;
    }

    /**
     * Function that groups an array of associative arrays by some key.
     * these will contain the original values.
     *
     * @param string $key   The key to group by
     * @param array  $array The array to group
     */
    public static function groupBy(string $key, array $array): array
    {
        $output = [];
        foreach ($array as $a) {
            if (!array_key_exists($key, $a)) {
                continue;
            }

            $output[$a[$key]][] = $a;
        }

        return $output;
    }

    /**
     * Checks if array has a value.
     */
    public static function has(array $array, mixed $value, bool $strict = false): bool
    {
        return in_array($value, $array, $strict);
    }

    /**
     * Determines if an array is a list.
     *
     * An array is a "list" if all array keys are sequential integers starting from 0 with no gaps in between.
     */
    public static function isList(array $array): bool
    {
        if ([] === $array) {
            return true;
        } // Consider empty array as list

        return array_keys($array) === range(0, count($array) - 1);
    }

    /**
     * Checks whether an array is associative or not.
     *
     * @param array $array The array to analyze
     *
     * @return bool true: The array is associative false: It's not
     */
    public static function isAssociative(array $array): bool
    {
        return false === ctype_digit(implode('', array_keys($array)));
    }

    public static function join(mixed $value, string $separator = ', '): string
    {
        if (true === is_string($value)) {
            return $value;
        }

        return implode($separator, $value);
    }

    /**
     * Takes an array and makes it associative by an argument.
     * If it is a string, it will be used as a key to pluck from the array.
     * Otherwise, the callable will be used to map the array.
     *
     * <code>
     * $array = [['id'=>1], ['id'=>2], ['id'=>3]];
     * $keyed = A::keyBy($array, 'id');
     *
     * // Now you can access the array by the id
     * </code>
     *
     * @template TValue
     *
     * @param array<TValue>                     $array
     * @param string|callable(TValue):array-key $keyBy
     *
     * @return array<array-key, TValue>
     */
    public static function keyBy(array $array, string|callable $keyBy): array
    {
        // check for strings first: a key name like 'count' or 'key'
        // is also a callable function name and must not be invoked
        $keys = true === is_string($keyBy) ? static::pluck($array, $keyBy) : static::map($array, $keyBy);

        if (count($keys) !== count($array)) {
            throw new \InvalidArgumentException('The "key by" argument must be a valid key or a callable');
        }

        return array_combine($keys, $array);
    }

    /**
     * Returns the last element of an array.
     *
     * @template T
     *
     * @param array<T> $array The source array
     *
     * @return T|null The last element
     */
    public static function last(array $array): mixed
    {
        if ([] === $array) {
            return null;
        }

        return $array[array_key_last($array)];
    }

    /**
     * A simple wrapper around array_map
     * with a sane argument order.
     *
     * @template TKey of array-key
     * @template TValue
     * @template TResult
     *
     * @param array<TKey, TValue>      $array
     * @param callable(TValue):TResult $map
     *
     * @return array<TKey, TResult>
     */
    public static function map(array $array, callable $map): array
    {
        return array_map($map, $array);
    }

    /**
     * Merges arrays recursively.
     *
     * If last argument is an integer, it defines the
     * behavior for elements with numeric keys;
     * - A::MERGE_OVERWRITE:  elements are overwritten, keys are preserved
     * - A::MERGE_APPEND:     elements are appended, keys are reset (default)
     * - A::MERGE_REPLACE:    non-associative arrays are completely replaced
     */
    public static function merge(array|int ...$arrays): array
    {
        // get mode from parameters
        $last = self::last($arrays);
        $mode = is_int($last) ? array_pop($arrays) : self::MERGE_APPEND;

        $merged = array_shift($arrays);

        // no arrays passed (or only a mode constant)
        if (false === is_array($merged)) {
            return [];
        }

        $join = array_shift($arrays);

        // only one array passed: nothing to merge into
        if (false === is_array($join)) {
            return $merged;
        }

        if (
            false === static::isAssociative($merged)
            && $mode === static::MERGE_REPLACE
        ) {
            $merged = $join;
        } else {
            foreach ($join as $key => $value) {
                // append to the merged array, don't overwrite numeric keys
                if (
                    true === is_int($key)
                    && $mode === static::MERGE_APPEND
                ) {
                    $merged[] = $value;

                // recursively merge the two array values
                } elseif (
                    true === is_array($value)
                    && true === isset($merged[$key])
                    && true === is_array($merged[$key])
                ) {
                    $merged[$key] = static::merge($merged[$key], $value, $mode);

                // simply overwrite with the value from the second array
                } else {
                    $merged[$key] = $value;
                }
            }

            if ($mode === static::MERGE_APPEND) {
                // the keys don't make sense anymore, reset them
                // array_merge() is the simplest way to renumber
                // arrays that have both numeric and string keys;
                // besides the keys, nothing changes here
                $merged = array_merge($merged, []);
            }
        }

        // if more than two arrays need to be merged, add the result
        // as first array and the mode to the end and call the method again
        if (count($arrays) > 0) {
            array_unshift($arrays, $merged);
            $arrays[] = $mode;

            return static::merge(...$arrays);
        }

        return $merged;
    }

    /**
     * Move an array item to a new index.
     *
     * @template T
     *
     * @param list<T> $array
     *
     * @return list<T>
     *
     * @throws \Exception
     */
    public static function move(array $array, int $from, int $to): array
    {
        $total = count($array);

        if ($from >= $total || $from < 0) {
            throw new \RuntimeException('Invalid "from" index');
        }

        if ($to >= $total || $to < 0) {
            throw new \RuntimeException('Invalid "to" index');
        }

        // remove the item from the array
        $item = array_splice($array, $from, 1);

        // inject it at the new position
        array_splice($array, $to, 0, $item);

        return $array;
    }

    /**
     * Checks for missing elements in an array.
     *
     * @template T of array-key
     *
     * @param array    $array    The source array
     * @param array<T> $required An array of required keys
     *
     * @return list<T> An array of missing fields. If this
     *                 is empty, nothing is missing.
     */
    public static function missing(array $array, array $required = []): array
    {
        return array_values(array_diff($required, array_keys($array)));
    }

    /**
     * Normalizes an array into a nested form by converting
     * dot notation in keys to nested structures.
     *
     * @param array $ignore List of keys in dot notation that should
     *                      not be converted to a nested structure
     */
    public static function nest(array $array, array $ignore = []): array
    {
        // convert a simple ignore list to a nested $key => true array
        if (true === isset($ignore[0])) {
            $ignore = array_map(static fn () => true, array_flip($ignore));
            $ignore = self::nest($ignore);
        }

        $result = [];

        foreach ($array as $fullKey => $value) {
            // extract the first part of a multi-level key, keep the others
            $subKeys = is_int($fullKey) ? [$fullKey] : explode('.', $fullKey);
            $key = array_shift($subKeys);

            // skip the magic for ignored keys
            if (($ignore[$key] ?? null) === true) {
                $result[$fullKey] = $value;
                continue;
            }

            // untangle elements where the key uses dot notation
            if (count($subKeys) > 0) {
                $value = static::nestByKeys($value, $subKeys);
            }

            // now recursively do the same for each array level if needed
            if (true === is_array($value)) {
                $value = static::nest($value, $ignore[$key] ?? []);
            }

            // merge arrays with previous results if necessary
            // (needed when the same keys are used both with and without dot notation)
            if (
                true === is_array($result[$key] ?? null)
                && true === is_array($value)
            ) {
                $value = array_replace_recursive($result[$key], $value);
            }

            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Recursively creates a nested array from a set of keys
     * with a key on each level.
     *
     * @param mixed           $value Arbitrary value that will end up at the bottom of the tree
     * @param list<array-key> $keys  List of keys to use sorted from the topmost level
     *
     * @return array|mixed Nested array or (if `$keys` is empty) the input `$value`
     */
    public static function nestByKeys(mixed $value, array $keys): mixed
    {
        // shift off the first key from the list
        $firstKey = array_shift($keys);

        // stop further recursion if there are no more keys
        if (null === $firstKey) {
            return $value;
        }

        // return one level of the output tree, recurse further
        return [
            $firstKey => static::nestByKeys($value, $keys),
        ];
    }

    /**
     * Get a subset of the items from the given array.
     */
    public static function only(array $array, array|string $keys): array
    {
        return array_intersect_key($array, array_flip((array) $keys));
    }

    /**
     * Plucks a single column from an array.
     *
     * @param array  $array The source array
     * @param string $key   The key name of the column to extract
     *
     * @return list<mixed> the result array with all values
     *                     from that column
     */
    public static function pluck(array $array, string $key): array
    {
        $output = [];
        foreach ($array as $a) {
            if (true !== isset($a[$key])) {
                continue;
            }

            $output[] = $a[$key];
        }

        return $output;
    }

    /**
     * Prepends the given array.
     */
    public static function prepend(array $array, array $prepend): array
    {
        return $prepend + $array;
    }

    /**
     * Convert the array into a query string.
     */
    public static function query(array $array): string
    {
        return http_build_query($array, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Returns a number of random elements from an array,
     * either in original or shuffled order.
     * Keys are preserved in both modes.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $array
     * @param positive-int        $count
     *
     * @return array<TKey, TValue>
     */
    public static function random(array $array, int $count = 1, bool $shuffle = false): array
    {
        if ($shuffle) {
            return array_slice(self::shuffle($array), 0, $count, true);
        }

        if (1 === $count) {
            $key = array_rand($array);

            return [$key => $array[$key]];
        }

        return self::get($array, array_rand($array, $count));
    }

    /**
     * Reduce an array to a single value.
     *
     * @template TValue
     * @template TCarry
     *
     * @param array<TValue>                   $array
     * @param callable(TCarry, TValue):TCarry $callback
     * @param TCarry                          $initial
     *
     * @return TCarry
     */
    public static function reduce(array $array, callable $callback, mixed $initial = null): mixed
    {
        return array_reduce($array, $callback, $initial);
    }

    /**
     * Deep search for a value in an array.
     */
    public static function search($key, array $array): mixed
    {
        if (isset($array[$key])) {
            return $array[$key];
        }

        foreach ($array as $value) {
            if (is_array($value) && ($result = self::search($key, $value))) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Returns a slice of an array.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $array
     *
     * @return array<TKey, TValue>
     */
    public static function slice(
        array $array,
        int $offset,
        ?int $length = null,
        bool $preserveKeys = false,
    ): array {
        return array_slice($array, $offset, $length, $preserveKeys);
    }

    /**
     * Checks if at least one element in the array passes the test.
     *
     * <code>
     * $array = [1, 30, 39, 29, 10, 'foo' => 12, 13];
     *
     * $isAboveThreshold = fn($value) => $value > 30;
     * echo A::some($array, $isAboveThreshold) ? 'true' : 'false';
     * // output: 'true'
     *
     * $isStringKey = fn($value, $key) => is_string($key);
     * echo A::some($array, $isStringKey) ? 'true' : 'false';
     * // output: 'true'
     * </code>
     *
     * @param callable(mixed $value, int|string $key, array $array):bool $test
     */
    public static function some(array $array, callable $test): bool
    {
        foreach ($array as $key => $value) {
            if ($test($value, $key, $array)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sorts a multi-dimensional array by a certain column.
     *
     * Rows without the column are sorted as if it was null.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $array     The source array
     * @param string              $field     The name of the column
     * @param string              $direction desc (descending) or asc (ascending)
     * @param int                 $method    A PHP sort method flag
     *
     * @return array<TKey, TValue> The sorted array
     */
    public static function sort(array $array, string $field, string $direction = 'desc', int $method = SORT_REGULAR): array
    {
        $direction = 'desc' === strtolower($direction) ? SORT_DESC : SORT_ASC;
        $helper = [];
        $result = [];

        // build the helper array
        foreach ($array as $key => $row) {
            $helper[$key] = $row[$field] ?? null;
        }

        // natural sorting
        if (SORT_DESC === $direction) {
            arsort($helper, $method);
        } else {
            asort($helper, $method);
        }

        // rebuild the original array
        foreach (array_keys($helper) as $key) {
            $result[$key] = $array[$key];
        }

        return $result;
    }

    /**
     * Shuffles an array and keeps the keys.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $array The source array
     *
     * @return array<TKey, TValue> The shuffled result array
     */
    public static function shuffle(array $array): array
    {
        $keys = array_keys($array);
        $new = [];

        shuffle($keys);

        // resort the array
        foreach ($keys as $key) {
            $new[$key] = $array[$key];
        }

        return $new;
    }

    /**
     * Sums an array.
     *
     * @param array<int|float|numeric-string> $array
     */
    public static function sum(array $array): int|float
    {
        return array_sum($array);
    }

    /**
     * Return array entries that start with the needle.
     */
    public static function startsWith(string $needle, array $haystack): ?array
    {
        $escapedNeedle = Str::escapeRegex($needle);
        $result = preg_grep("/^{$escapedNeedle}/i", $haystack);

        return empty($result) ? null : $result;
    }

    /**
     * Update an array with a second array
     * The second array can contain callbacks as values,
     * which will get the original values as argument.
     */
    public static function update(array $array, array $update): array
    {
        foreach ($update as $key => $value) {
            if (true === $value instanceof \Closure) {
                $array[$key] = call_user_func($value, static::get($array, $key));
            } else {
                $array[$key] = $value;
            }
        }

        return $array;
    }

    public static function unique(array $array): array
    {
        return array_unique($array);
    }

    /**
     * Remove key(s) from an array.
     *
     * Keys are matched using PHP's array-key semantics, so integer-like
     * string keys (e.g. `'1'`) and their integer counterparts (`1`) are
     * treated as equivalent.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue>          $array
     * @param int|string|array<int|string> $keys
     *
     * @return array<TKey, TValue>
     */
    public static function without(array $array, int|array|string $keys): array
    {
        if (is_int($keys) || is_string($keys)) {
            $keys = static::wrap($keys);
        }

        $exclude = array_flip($keys);

        return static::filter($array, static function ($value, $key) use ($exclude) {
            return false === isset($exclude[$key]);
        });
    }

    /**
     * Wraps the given value in an array
     * if it's not an array yet.
     *
     * @template T
     *
     * @param T|array<T>|null $value
     *
     * @return array<T>
     */
    public static function wrap($value): array
    {
        if (is_null($value)) {
            return [];
        }

        return !is_array($value) ? [$value] : $value;
    }
}
