<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

use SimpleXMLElement;

/**
 * The `Mime` class provides method
 * for MIME type detection or guessing
 * from different criteria like
 * extensions etc.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
class Mime
{
    /**
     * Extension to MIME type map.
     *
     * @var array<string, string|list<string>>
     */
    public static array $types = [
        '7z' => 'application/x-7z-compressed',
        'aac' => 'audio/aac',
        'ai' => 'application/postscript',
        'aif' => 'audio/x-aiff',
        'aifc' => 'audio/x-aiff',
        'aiff' => 'audio/x-aiff',
        'apng' => 'image/apng',
        'atom' => 'application/atom+xml',
        'avi' => 'video/x-msvideo',
        'avif' => 'image/avif',
        'bmp' => 'image/bmp',
        'css' => 'text/css',
        'csv' => ['text/csv', 'text/x-comma-separated-values', 'text/comma-separated-values'],
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'dotx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
        'dvi' => 'application/x-dvi',
        'eml' => 'message/rfc822',
        'eps' => 'application/postscript',
        'epub' => 'application/epub+zip',
        'exe' => ['application/vnd.microsoft.portable-executable', 'application/x-msdownload', 'application/octet-stream'],
        'flac' => 'audio/flac',
        'flv' => 'video/x-flv',
        'gif' => 'image/gif',
        'gtar' => 'application/x-gtar',
        'gz' => ['application/gzip', 'application/x-gzip'],
        'gzip' => ['application/gzip', 'application/x-gzip'],
        'heic' => 'image/heic',
        'heif' => 'image/heif',
        'htm' => 'text/html',
        'html' => 'text/html',
        'ico' => ['image/x-icon', 'image/vnd.microsoft.icon'],
        'ics' => 'text/calendar',
        'indd' => 'application/x-indesign',
        'java' => 'text/x-java-source',
        'js' => ['text/javascript', 'application/javascript', 'application/x-javascript'],
        'json' => ['application/json', 'text/json'],
        'j2k' => ['image/jp2'],
        'jp2' => ['image/jp2'],
        'jpg' => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'jpe' => ['image/jpeg', 'image/pjpeg'],
        'jxl' => 'image/jxl',
        'log' => ['text/plain', 'text/x-log'],
        'm4a' => 'audio/mp4',
        'm4v' => 'video/mp4',
        'md' => 'text/markdown',
        'mdown' => 'text/markdown',
        'mid' => 'audio/midi',
        'midi' => 'audio/midi',
        'mif' => 'application/vnd.mif',
        'mjs' => 'text/javascript',
        'mkv' => 'video/x-matroska',
        'mov' => 'video/quicktime',
        'movie' => 'video/x-sgi-movie',
        'mp2' => 'audio/mpeg',
        'mp3' => ['audio/mpeg', 'audio/mpg', 'audio/mpeg3', 'audio/mp3'],
        'mp4' => 'video/mp4',
        'mpe' => 'video/mpeg',
        'mpeg' => 'video/mpeg',
        'mpg' => 'video/mpeg',
        'mpga' => 'audio/mpeg',
        'odc' => 'application/vnd.oasis.opendocument.chart',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'oga' => 'audio/ogg',
        'ogg' => 'audio/ogg',
        'ogv' => 'video/ogg',
        'opus' => 'audio/opus',
        'otf' => 'font/otf',
        'pdf' => ['application/pdf', 'application/x-download'],
        'php' => ['text/php', 'text/x-php', 'application/x-httpd-php', 'application/php', 'application/x-php', 'application/x-httpd-php-source'],
        'php3' => ['text/php', 'text/x-php', 'application/x-httpd-php', 'application/php', 'application/x-php', 'application/x-httpd-php-source'],
        'phps' => ['text/php', 'text/x-php', 'application/x-httpd-php', 'application/php', 'application/x-php', 'application/x-httpd-php-source'],
        'pht' => ['text/php', 'text/x-php', 'application/x-httpd-php', 'application/php', 'application/x-php', 'application/x-httpd-php-source'],
        'phtml' => ['text/php', 'text/x-php', 'application/x-httpd-php', 'application/php', 'application/x-php', 'application/x-httpd-php-source'],
        'png' => 'image/png',
        'ppt' => ['application/vnd.ms-powerpoint', 'application/powerpoint'],
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'potx' => 'application/vnd.openxmlformats-officedocument.presentationml.template',
        'ps' => 'application/postscript',
        'psd' => ['image/vnd.adobe.photoshop', 'application/x-photoshop'],
        'py' => 'text/x-python',
        'qt' => 'video/quicktime',
        'rar' => ['application/vnd.rar', 'application/x-rar-compressed'],
        'rb' => 'text/x-ruby',
        'rss' => 'application/rss+xml',
        'rtf' => 'text/rtf',
        'rtx' => 'text/richtext',
        'scss' => 'text/x-scss',
        'shtml' => 'text/html',
        'svg' => 'image/svg+xml',
        'svgz' => 'image/svg+xml',
        'swf' => 'application/x-shockwave-flash',
        'tar' => 'application/x-tar',
        'text' => 'text/plain',
        'txt' => 'text/plain',
        'tgz' => ['application/gzip', 'application/x-tar'],
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
        'ttf' => 'font/ttf',
        'vtt' => 'text/vtt',
        'wasm' => 'application/wasm',
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave', 'audio/wave'],
        'wbxml' => ['application/vnd.wap.wbxml', 'application/wbxml'],
        'weba' => 'audio/webm',
        'webm' => ['video/webm', 'audio/webm'],
        'webmanifest' => 'application/manifest+json',
        'webp' => 'image/webp',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'word' => ['application/msword', 'application/octet-stream'],
        'xhtml' => 'application/xhtml+xml',
        'xht' => 'application/xhtml+xml',
        'xml' => ['application/xml', 'text/xml'],
        'xl' => 'application/vnd.ms-excel',
        'xls' => ['application/vnd.ms-excel', 'application/excel', 'application/msexcel'],
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xltx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.template',
        'xsl' => ['application/xslt+xml', 'application/xml', 'text/xml'],
        'yaml' => ['application/yaml', 'text/yaml'],
        'yml' => ['application/yaml', 'text/yaml'],
        'zip' => ['application/zip', 'application/x-zip', 'application/x-zip-compressed'],
    ];

    /**
     * Fixes an invalid MIME type guess for the given file.
     */
    public static function fix(string $file, ?string $mime = null, ?string $extension = null): ?string
    {
        // fixing map
        $map = [
            'text/html' => [
                'svg' => [self::class, 'fromSvg'],
            ],
            'text/plain' => [
                'css' => 'text/css',
                'json' => 'application/json',
                'mjs' => 'text/javascript',
                'svg' => [self::class, 'fromSvg'],
            ],
            'text/x-asm' => [
                'css' => 'text/css',
            ],
            'image/svg' => [
                'svg' => 'image/svg+xml',
            ],
        ];

        // Guarded: a null mime or extension would index the map with null,
        // which PHP 8.5 deprecates.
        $mode = (null !== $mime && null !== $extension) ? ($map[$mime][$extension] ?? null) : null;

        if ($mode) {
            if (true === is_callable($mode)) {
                // A detector that cannot confirm the type (a .svg that is
                // not SVG) keeps the original guess.
                return $mode($file, $mime, $extension) ?: $mime;
            }

            if (true === is_string($mode)) {
                return $mode;
            }
        }

        return $mime;
    }

    /**
     * Guesses a MIME type by extension.
     */
    public static function fromExtension(string $extension): ?string
    {
        $mime = static::$types[$extension] ?? null;

        return true === is_array($mime) ? array_shift($mime) : $mime;
    }

    /**
     * Returns the MIME type of file.
     */
    public static function fromFileInfo(string $file): false|string
    {
        if (true === function_exists('finfo_file') && true === file_exists($file)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            // No finfo_close(): the object frees itself, and 8.5 deprecates the call.
            return finfo_file($finfo, $file);
        }

        return false;
    }

    /**
     * Returns the MIME type of a file.
     */
    public static function fromMimeContentType(string $file): false|string
    {
        if (true === function_exists('mime_content_type') && true === file_exists($file)) {
            return mime_content_type($file);
        }

        return false;
    }

    /**
     * Tries to detect a valid SVG and returns the MIME type accordingly.
     */
    public static function fromSvg(string $file): false|string
    {
        if (false === is_file($file)) {
            return false;
        }

        // Cap how much we read — SVGs are text and we only need the root
        // element; this avoids slurping a huge crafted file into memory.
        $contents = file_get_contents($file, false, null, 0, 1024 * 1024);

        if (false === $contents || '' === $contents) {
            return false;
        }

        // Suppress libxml warnings and parse without network access.
        // simplexml_load_string() returns false on malformed input instead of
        // throwing — unlike the SimpleXMLElement constructor, which raised an
        // uncaught exception on attacker-supplied broken XML.
        // LIBXML_NONET blocks external entity/DTD fetches; LIBXML_NOENT is NOT
        // set, so entities are never expanded.
        $previous = libxml_use_internal_errors(true);

        try {
            $svg = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (false !== $svg && 'svg' === $svg->getName()) {
            return 'image/svg+xml';
        }

        return false;
    }

    /**
     * Tests if a given MIME type is matched by an `Accept` header
     * pattern; returns true if the MIME type is contained at all.
     */
    public static function isAccepted(string $mime, string $pattern): bool
    {
        $accepted = Str::accepted($pattern);

        foreach ($accepted as $m) {
            if (true === static::matches($mime, $m['value'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tests if a MIME wildcard pattern from an `Accept` header
     * matches a given type.
     */
    public static function matches(string $test, string $wildcard): bool
    {
        return true === fnmatch($wildcard, $test, FNM_PATHNAME);
    }

    /**
     * Returns the extension for a given MIME type.
     */
    public static function toExtension(?string $mime = null): string|false
    {
        foreach (static::$types as $key => $value) {
            if (
                true === is_array($value)
                && true === in_array($mime, $value, true)
            ) {
                return $key;
            }

            if ($value === $mime) {
                return $key;
            }
        }

        return false;
    }

    /**
     * Returns all available extensions for a given MIME type.
     *
     * @return list<string>
     */
    public static function toExtensions(
        ?string $mime = null,
        bool $matchWildcards = false,
    ): array {
        // get all extensions
        $extensions = array_keys(static::$types);

        // filter extensions for given MIME type
        $extensions = A::filter(
            $extensions,
            static function ($extension) use ($mime, $matchWildcards) {
                // get corresponding MIME types as array
                $mimes = A::wrap(static::$types[$extension]);

                if (true === $matchWildcards) {
                    // check if at least one MIME type with wildcards matches
                    return A::some(
                        $mimes,
                        static fn (string $v): bool => static::matches($v, $mime)
                    );
                }

                // check if at least one MIME type matches exactly
                return in_array($mime, $mimes, true);
            }
        );

        // renumber array with consecutive keys
        return array_values($extensions);
    }

    /**
     * Returns the MIME type of a file.
     */
    public static function type(string $file, ?string $extension = null): false|string|null
    {
        // use the standard finfo extension
        $mime = static::fromFileInfo($file);

        // use the mime_content_type function
        if (false === $mime) {
            $mime = static::fromMimeContentType($file);
        }

        // get the extension or extract it from the filename
        $extension ??= F::extension($file);

        // try to guess the mime type at least
        if (false === $mime) {
            $mime = static::fromExtension($extension);
        }

        // fix broken mime detection
        return static::fix($file, $mime, $extension);
    }

    /**
     * Returns all detectable MIME types.
     *
     * @return array<string, string|list<string>>
     */
    public static function types(): array
    {
        return static::$types;
    }
}
