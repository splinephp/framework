<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

/**
 * Localization class, roughly inspired by VueI18n.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class I18n
{
    /**
     * Custom loader function.
     */
    public static ?\Closure $load = null;

    /**
     * Current locale.
     */
    public static string|\Closure|null $locale = 'en';

    /**
     * All registered translations.
     *
     * @var array<string, array<string, mixed>>
     */
    public static array $translations = [];

    /**
     * The fallback locale or a list of fallback locales.
     *
     * @var string|array<string>|\Closure|null
     */
    public static string|array|\Closure|null $fallback = ['en'];

    /**
     * Cache of `NumberFormatter` objects by locale.
     *
     * @var array<string, \NumberFormatter>
     */
    protected static array $decimalsFormatters = [];

    /**
     * Boot-time snapshot of the static configuration, captured via
     * snapshot(). reset() restores it, so per-request mutations (a locale set
     * from the authenticated user, request-scoped translation overrides)
     * cannot leak into the next request on a long-running worker, while
     * translations and loaders registered during boot survive.
     *
     * @var array{load: ?\Closure, locale: string|\Closure|null, translations: array, fallback: string|array|\Closure|null}|null
     */
    private static ?array $bootState = null;

    /**
     * Capture the current static configuration as the boot state.
     *
     * If your application configures I18n and runs on a long-lived worker
     * runtime, call this once after boot and reset() after each request.
     * Calling it again replaces the snapshot.
     */
    public static function snapshot(): void
    {
        static::$bootState = [
            'load' => static::$load,
            'locale' => static::$locale,
            'translations' => static::$translations,
            'fallback' => static::$fallback,
        ];
    }

    /**
     * Restore the boot-time configuration, discarding request-scoped
     * mutations. Without a snapshot the hard defaults are restored. The
     * NumberFormatter cache is kept — it is keyed by locale and holds no
     * request state.
     */
    public static function reset(): void
    {
        $state = static::$bootState ?? [
            'load' => null,
            'locale' => 'en',
            'translations' => [],
            'fallback' => ['en'],
        ];

        static::$load = $state['load'];
        static::$locale = $state['locale'];
        static::$translations = $state['translations'];
        static::$fallback = $state['fallback'];
    }

    /**
     * Returns the list of fallback locales.
     *
     * @return array<string>
     */
    public static function fallbacks(): array
    {
        // Resolve into a local: never overwrite the static, or a per-request
        // Closure would be replaced by the first request's value and leak
        // across requests in a long-running worker.
        $fallback = static::$fallback;

        // only a Closure is resolved: a plain locale string that happens
        // to name a PHP function (or an array that looks like a callable)
        // must not be executed
        if ($fallback instanceof \Closure) {
            $fallback = $fallback();
        }

        if (true === is_array($fallback)) {
            return $fallback;
        }

        if (true === is_string($fallback)) {
            return [$fallback];
        }

        return ['en'];
    }

    /**
     * Returns singular or plural depending on the given number.
     *
     * @param bool $none If true, 'none' will be returned if the count is 0
     *
     * @return 'none'|'singular'|'plural'
     */
    public static function form(int $count, bool $none = false): string
    {
        if (true === $none && 0 === $count) {
            return 'none';
        }

        return match ($count) {
            1 => 'singular',
            default => 'plural',
        };
    }

    /**
     * Formats a number.
     */
    public static function formatNumber(
        int|float $number,
        ?string $locale = null,
    ): string {
        $locale ??= static::locale();
        $formatter = static::decimalNumberFormatter($locale);
        $number = $formatter?->format($number) ?? $number;

        return (string) $number;
    }

    /**
     * Returns the current locale code.
     */
    public static function locale(): string
    {
        // Resolve into a local: never overwrite the static, or a per-request
        // Closure would be replaced by the first request's value and leak
        // across requests in a long-running worker.
        $locale = static::$locale;

        // only a Closure is resolved, never a string naming a PHP function
        if ($locale instanceof \Closure) {
            $locale = $locale();
        }

        if (true === is_string($locale)) {
            return $locale;
        }

        return 'en';
    }

    /**
     * Translate by key and then replace
     * placeholders in the text.
     *
     * @param string|array|null $fallback Fallback text or, if it is an array, the replacements
     */
    public static function template(
        string $key,
        string|array|null $fallback = null,
        ?array $replace = null,
        ?string $locale = null,
    ): string {
        if (true === is_array($fallback)) {
            $replace = $fallback;
            $fallback = null;
            $locale = null;
        }

        $template = static::translate($key, $fallback, $locale);

        return Str::template($template, $replace ?? [], ['fallback' => '-']);
    }

    /**
     * Translates either a given i18n key from global translations
     * or chooses correct entry from array of translations
     * according to the currently set locale.
     */
    public static function translate(
        string|array|null $key,
        string|array|null $fallback = null,
        ?string $locale = null,
    ): string|array|\Closure|null {
        // use current locale if no specific is passed
        $locale ??= static::locale();

        // There are two main use cases that we will treat separately:
        // (1) with a string representing an i18n key to be looked up
        // (2) an array with entries per locale
        //
        // Both with various ways of handling fallbacks, provided
        // explicitly via the parameter and/or from global defaults.

        // (1) string $key: look up i18n string from global translations
        if (true === is_string($key)) {
            // look up locale in global translations list;
            // only a missing entry or an empty string falls through,
            // so falsy translations like "0" are returned as-is
            $result = static::entry(static::translation($locale), $key);

            if (null !== $result) {
                return $result;
            }

            // prefer any direct provided $fallback
            // over further fallback alternatives
            if (null !== $fallback) {
                if (true === is_array($fallback)) {
                    return static::translate($fallback, null, $locale);
                }

                return $fallback;
            }

            // last resort: try using the fallback locales
            foreach (static::fallbacks() as $code) {
                // skip locale if we have already tried to save performance
                if ($code === $locale) {
                    continue;
                }

                $result = static::entry(static::translation($code), $key);

                if (null !== $result) {
                    return $result;
                }
            }

            return null;
        }

        // --------
        // (2) array|null $key with entries per locale

        // language code, e.g. `es` for `es_ES` locale
        $language = Str::before($locale, '_');

        // try entry for long and short locale
        $result = static::entry($key, $locale)
            ?? static::entry($key, $language);

        if (null !== $result) {
            return $result;
        }

        // if the array as a global wildcard entry,
        // use this one as i18n key and try to resolve
        // this via part (1) of this method
        $wildcard = static::entry($key, '*');

        if (null !== $wildcard) {
            $result = static::translate($wildcard, $wildcard, $locale);

            if (null !== $result) {
                return $result;
            }
        }

        // if the $fallback parameter is an array, we can assume
        // that it's also an array with entries per locale:
        // check with long and short locale if we find a matching entry
        $result = static::entry($fallback, $locale)
            ?? static::entry($fallback, $language);

        if (null !== $result) {
            return $result;
        }

        // all options for long/short actual locale have been exhausted,
        // revert to the list of fallback locales and try with each of them
        foreach (static::fallbacks() as $code) {
            // first on the original input, then on the fallback
            $result = static::entry($key, $code)
                ?? static::entry($fallback, $code);

            if (null !== $result) {
                return $result;
            }
        }

        // if a string was provided as fallback, use that one
        if (true === is_string($fallback)) {
            return $fallback;
        }

        // otherwise the first array element of the input
        // or the first array element of the fallback
        // (an empty array has no first element: reset() would return
        // `false`, which violates the return type)
        if (true === is_array($key) && [] !== $key) {
            return reset($key);
        }

        if (true === is_array($fallback) && [] !== $fallback) {
            return reset($fallback);
        }

        return null;
    }

    /**
     * Returns the current or any other translation
     * by locale. If the translation does not exist
     * yet, the loader will try to load it, if defined.
     *
     * @return array<string, mixed>
     */
    public static function translation(?string $locale = null): array
    {
        $locale ??= static::locale();

        if ($translation = static::$translations[$locale] ?? null) {
            return $translation;
        }

        if (static::$load instanceof \Closure) {
            return static::$translations[$locale] = (static::$load)($locale);
        }

        // try to use language code, e.g. `es` when locale is `es_ES`
        if ($translation = static::$translations[Str::before($locale, '_')] ?? null) {
            return $translation;
        }

        return static::$translations[$locale] = [];
    }

    /**
     * Returns all loaded or defined translations.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function translations(): array
    {
        return static::$translations;
    }

    /**
     * Returns the entry for the key or `null`
     * if it is missing or an empty string.
     */
    protected static function entry(
        array|string|null $values,
        string $key,
    ): mixed {
        if (false === is_array($values)) {
            return null;
        }

        $value = $values[$key] ?? null;

        if ('' === $value) {
            return null;
        }

        return $value;
    }

    /**
     * Returns (and creates) a decimal number formatter for a given locale.
     */
    protected static function decimalNumberFormatter(
        string $locale,
    ): ?\NumberFormatter {
        if ($formatter = static::$decimalsFormatters[$locale] ?? null) {
            return $formatter;
        }

        if (
            true !== extension_loaded('intl')
            || true !== class_exists('NumberFormatter')
        ) {
            return null; // @codeCoverageIgnore
        }

        return static::$decimalsFormatters[$locale] = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
    }

    /**
     * Translates amounts.
     *
     * Translation definition options:
     * - Translation is a simple string: `{{ count }}` gets replaced in the template
     * - Translation is an array with a value for each count: Chooses the correct template and
     *   replaces `{{ count }}` in the template; if no specific template for the input count is
     *   defined, the template that is defined last in the translation array is used
     * - Translation is a callback with a `$count` argument: Returns the callback return value
     *
     * @param bool $formatNumber If set to `false`, the count is not formatted
     */
    public static function translateCount(
        string $key,
        int $count,
        ?string $locale = null,
        bool $formatNumber = true,
    ) {
        $locale ??= static::locale();
        $translation = static::translate($key, null, $locale);

        if (null === $translation) {
            return null;
        }

        if ($translation instanceof \Closure) {
            return $translation($count);
        }

        $message = match (true) {
            is_string($translation) => $translation,
            isset($translation[$count]) => $translation[$count],
            default => end($translation),
        };

        if (true === $formatNumber) {
            $count = static::formatNumber($count, $locale);
        }

        return Str::template($message, compact('count'));
    }
}
