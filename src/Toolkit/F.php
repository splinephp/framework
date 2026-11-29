<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

use Exception;

/**
 * The `F` class provides methods for
 * dealing with files on the file system
 * level, like creating, reading,
 * deleting, copying or validatings files.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
class F
{
    /**
     * Cache for loaded files when using `load()` with `cache: true`.
     *
     * @var array<string, mixed>
     */
    public static array $loadCache = [];

    /**
     * File types with their extensions.
     *
     * @var array<string, list<string>>
     */
    public static array $types = [
        'archive' => [
            'gz',
            'gzip',
            'tar',
            'tgz',
            'zip',
        ],
        'audio' => [
            'aif',
            'aiff',
            'flac',
            'm4a',
            'midi',
            'mp3',
            'oga',
            'ogg',
            'opus',
            'wav',
            'weba',
        ],
        'code' => [
            'css',
            'js',
            'json',
            'java',
            'htm',
            'html',
            'mjs',
            'php',
            'rb',
            'py',
            'scss',
            'xml',
            'yaml',
            'yml',
        ],
        'document' => [
            'csv',
            'doc',
            'docx',
            'dotx',
            'ics',
            'indd',
            'md',
            'mdown',
            'odc',
            'odp',
            'odt',
            'pdf',
            'ppt',
            'pptx',
            'rtf',
            'txt',
            'xl',
            'xls',
            'xlsx',
            'xltx',
        ],
        'image' => [
            'ai',
            'avif',
            'bmp',
            'gif',
            'eps',
            'heic',
            'heif',
            'ico',
            'j2k',
            'jp2',
            'jpeg',
            'jpg',
            'jpe',
            'jxl',
            'png',
            'ps',
            'psd',
            'svg',
            'tif',
            'tiff',
            'webp',
        ],
        'video' => [
            'avi',
            'flv',
            'm4v',
            'mkv',
            'mov',
            'movie',
            'mpe',
            'mpg',
            'mp4',
            'ogg',
            'ogv',
            'swf',
            'webm',
        ],
    ];

    /**
     * @var list<string>
     */
    public static array $units = [
        'B',
        'KB',
        'MB',
        'GB',
        'TB',
        'PB',
        'EB',
        'ZB',
        'YB',
    ];

    /**
     * Appends new content to an existing file.
     *
     * @param string $file    The path for the file
     * @param mixed  $content Either a string or an array. Arrays will be converted to JSON.
     *
     * @throws \Exception
     */
    public static function append(string $file, mixed $content): bool
    {
        return static::write($file, $content, true);
    }

    /**
     * Returns the file content as base64 encoded string.
     *
     * @param string $file The path for the file
     */
    public static function base64(string $file): string
    {
        $content = static::read($file);

        return false !== $content ? base64_encode($content) : '';
    }

    /**
     * Copy a file to a new location.
     *
     * @throws \Exception
     */
    public static function copy(string $source, string $target, bool $force = false): bool
    {
        if (false === file_exists($source) || (true === file_exists($target) && false === $force)) {
            return false;
        }

        $directory = dirname($target);

        // create the parent directory if it does not exist
        if (false === is_dir($directory)) {
            Dir::make($directory, true);
        }

        return copy($source, $target);
    }

    /**
     * Just an alternative for dirname() to stay consistent.
     *
     * <code>
     *
     * $dirname = F::dirname('/var/www/test.txt');
     * // dirname is /var/www
     *
     * </code>
     *
     * @param string $file The path
     */
    public static function dirname(string $file): string
    {
        return dirname($file);
    }

    /**
     * Checks if the file exists on disk.
     */
    public static function exists(string $file, ?string $in = null): bool
    {
        try {
            static::realpath($file, $in);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Gets the extension of a file.
     *
     * @param string|null $file      The filename or path
     * @param string|null $extension Set an optional extension to overwrite the current one
     */
    public static function extension(
        ?string $file = null,
        ?string $extension = null,
    ): string {
        // pathinfo() and name() reject null under strict types
        $file ??= '';

        // overwrite the current extension
        if (null !== $extension) {
            return static::name($file).'.'.$extension;
        }

        // return the current extension
        return Str::lower(pathinfo($file, PATHINFO_EXTENSION));
    }

    /**
     * Converts a file extension to a mime type.
     */
    public static function extensionToMime(string $extension): ?string
    {
        return Mime::fromExtension($extension);
    }

    /**
     * Returns the file type for a passed extension.
     */
    public static function extensionToType(string $extension): string|false
    {
        foreach (static::$types as $type => $extensions) {
            if (true === in_array($extension, $extensions)) {
                return $type;
            }
        }

        return false;
    }

    /**
     * Returns all extensions for a certain file type.
     *
     * @return list<string>
     */
    public static function extensions(?string $type = null): array
    {
        if (null === $type) {
            return array_keys(Mime::types());
        }

        return static::$types[$type] ?? [];
    }

    /**
     * Extracts the filename from a file path.
     *
     * <code>
     *
     * $filename = F::filename('/var/www/test.txt');
     * // filename is test.txt
     *
     * </code>
     *
     * @param string $name The path
     */
    public static function filename(string $name): string
    {
        return pathinfo($name, PATHINFO_BASENAME);
    }

    /**
     * Invalidate opcode cache for file.
     *
     * @param string $file The path of the file
     */
    public static function invalidateOpcodeCache(string $file): bool
    {
        $restrictApi = ini_get('opcache.restrict_api');
        if (
            function_exists('opcache_invalidate')
            && (false === $restrictApi || 0 === strlen($restrictApi))
        ) {
            return opcache_invalidate($file, true);
        }

        return false;
    }

    /**
     * Checks if a file is of a certain type.
     *
     * @param string $file  Full path to the file
     * @param string $value An extension or mime type
     */
    public static function is(string $file, string $value): bool
    {
        // check for the extension
        if (true === in_array($value, static::extensions())) {
            return static::extension($file) === $value;
        }

        // check for the mime type
        if (str_contains($value, '/')) {
            return static::mime($file) === $value;
        }

        return false;
    }

    /**
     * Checks if the file is readable.
     */
    public static function isReadable(string $file): bool
    {
        return is_readable($file);
    }

    /**
     * Checks if the file is writable.
     */
    public static function isWritable(string $file): bool
    {
        if (false === file_exists($file)) {
            return is_writable(dirname($file));
        }

        return is_writable($file);
    }

    /**
     * Create a (symbolic) link to a file.
     *
     * @throws \Exception
     */
    public static function link(string $source, string $link, string $method = 'link'): bool
    {
        Dir::make(dirname($link), true);

        if (true === is_file($link)) {
            return true;
        }

        if (false === is_file($source)) {
            throw new \Exception(sprintf('The file "%s" does not exist and cannot be linked', $source));
        }

        try {
            return true === $method($source, $link);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Loads a file and returns the result or `false` if the
     * file to load does not exist.
     *
     * @param array $data  Optional array of variables to extract in the variable scope
     * @param bool  $cache Return the result of an earlier cached load of the same
     *                     path and cache this result (the file is included only once)
     */
    public static function load(string $file, mixed $fallback = null, array $data = [], bool $cache = false): mixed
    {
        // return cached result if available
        if (true === $cache && true === array_key_exists($file, static::$loadCache)) {
            return static::$loadCache[$file];
        }

        if (false === is_file($file)) {
            return $fallback;
        }

        // we use the loadIsolated() method here to prevent the included
        // file from overwriting our $fallback in this variable scope; see
        // https://www.php.net/manual/en/function.include.php#example-124
        $result = static::loadIsolated($file, $data);

        if (null !== $fallback && gettype($result) !== gettype($fallback)) {
            return $fallback;
        }

        // cache the result if requested
        if (true === $cache) {
            static::$loadCache[$file] = $result;
        }

        return $result;
    }

    /**
     * Loads a file with as little as possible in the variable scope.
     *
     * @param array $data Optional array of variables to extract in the variable scope
     */
    protected static function loadIsolated(string $file, array $data = [])
    {
        $___file___ = $file;
        extract($data, EXTR_SKIP);

        return include $___file___;
    }

    /**
     * Loads a file using `include_once()` and
     * returns whether loading was successful.
     */
    public static function loadOnce(string $file): bool
    {
        if (false === is_file($file)) {
            return false;
        }

        include_once $file;

        return true;
    }

    /**
     * Returns the mime type of a file.
     */
    public static function mime(string $file): ?string
    {
        $mime = Mime::type($file);

        return false !== $mime ? $mime : null;
    }

    /**
     * Converts a mime type to a file extension.
     */
    public static function mimeToExtension(?string $mime = null): string|false
    {
        return Mime::toExtension($mime);
    }

    /**
     * Returns the type for a given mime.
     */
    public static function mimeToType(string $mime): string|false
    {
        $ext = Mime::toExtension($mime);

        return false !== $ext ? static::extensionToType($ext) : false;
    }

    /**
     * Get the file's last modification time.
     *
     * @param 'date'|'intl'|'strftime'|null $handler Custom date handler or `null`
     *                                               for the globally configured one
     *
     * @return ($format is null ? int|false : string|false)
     */
    public static function modified(
        string $file,
        string|\IntlDateFormatter|null $format = null,
        ?string $handler = null,
    ): string|int|false {
        if (true !== file_exists($file)) {
            return false;
        }

        $modified = filemtime($file);

        return Str::date($modified, $format, $handler);
    }

    /**
     * Moves a file to a new location.
     *
     * @param string $oldRoot The current path for the file
     * @param string $newRoot The path to the new location
     * @param bool   $force   Force move if the target file exists
     */
    public static function move(string $oldRoot, string $newRoot, bool $force = false): bool
    {
        // check if the file exists
        if (false === file_exists($oldRoot)) {
            return false;
        }

        if (true === file_exists($newRoot)) {
            if (false === $force) {
                return false;
            }

            // delete the existing file
            static::remove($newRoot);
        }

        $directory = dirname($newRoot);

        // create the parent directory if it does not exist
        if (false === is_dir($directory)) {
            Dir::make($directory, true);
        }

        // atomically moving the file will only work if
        // source and target are on the same filesystem
        $oldStat = @stat($oldRoot);
        $targetStat = @stat($directory);

        if (false !== $oldStat && false !== $targetStat && $oldStat['dev'] === $targetStat['dev']) {
            // same filesystem, we can move the file
            return true === rename($oldRoot, $newRoot);
        }

        // @codeCoverageIgnoreStart
        // not the same filesystem; we need to copy
        // the file and unlink the source afterwards
        if (true === copy($oldRoot, $newRoot)) {
            return true === unlink($oldRoot);
        }

        // copying failed, ensure the new root isn't there
        // (e.g. if the file could be created but there's no
        // more remaining disk space to write its contents)
        static::remove($newRoot);

        return false;
        // @codeCoverageIgnoreEnd
    }

    /**
     * Extracts the name from a file path or filename without extension.
     *
     * @param string $name The path or filename
     */
    public static function name(string $name): string
    {
        return pathinfo($name, PATHINFO_FILENAME);
    }

    /**
     * Converts an integer size into a human readable format.
     *
     * @param int|string|array  $size   The file size, a file path or array of paths
     * @param string|false|null $locale Locale for number formatting,
     *                                  `null` for the current locale,
     *                                  `false` to disable number formatting
     */
    public static function niceSize(
        int|string|array $size,
        string|false|null $locale = null,
    ): string {
        // file mode
        if (true === is_string($size) || true === is_array($size)) {
            $size = static::size($size);
        }

        // make sure it's an int
        $size = (int) $size;

        // avoid errors for invalid sizes
        if ($size <= 0) {
            return '0 KB';
        }

        // the math magic
        $unit = (int) floor(log($size, 1024));
        $size = round($size / 1024 ** $unit, 2);

        // format the number if requested
        if (false !== $locale) {
            $size = I18n::formatNumber($size, $locale);
        }

        return $size.' '.static::$units[$unit];
    }

    /**
     * Reads a specific byte range from a file; returns `false`
     * for URLs and files that don't exist.
     *
     * @param int      $offset The byte offset to start reading from
     * @param int|null $length The number of bytes to read (`null` = read to end)
     */
    public static function range(string $file, int $offset = 0, ?int $length = null): string|false
    {
        // never open stream wrappers (http://, phar://, php://, ...)
        if (true === str_contains($file, '://')) {
            return false;
        }

        // exit early on empty paths that would trigger a PHP `ValueError`
        if ('' === $file || false === is_file($file) || false === is_readable($file)) {
            return false;
        }

        if ($offset < 0 || (null !== $length && $length < 0)) {
            return false;
        }

        $handle = @fopen($file, 'rb');

        if (false === $handle) {
            return false; // @codeCoverageIgnore
        }

        try {
            if ($offset > 0 && 0 !== fseek($handle, $offset)) {
                return false; // @codeCoverageIgnore
            }

            // `fread()` fails for a length of 0,
            // e.g. for empty files or at the end of the file
            $length ??= max(0, (int) filesize($file) - $offset);

            return $length > 0 ? fread($handle, $length) : '';
        } finally {
            fclose($handle);
        }
    }

    /**
     * Reads the content of a file; returns `false`
     * for URLs and files that don't exist.
     */
    public static function read(string $file): string|false
    {
        // never fetch remote URLs or open other stream wrappers
        // (phar://, php://, data://, ...) through a plain file read
        if (true === str_contains($file, '://')) {
            return false;
        }

        // exit early on empty paths that would trigger a PHP `ValueError`
        if ('' === $file) {
            return false;
        }

        // on Docker Desktop mounts, a file just replaced via `rename()` can
        // fail to open for a few ms although it is still listed: retry
        for ($attempt = 1; $attempt <= 15; ++$attempt) {
            // a file that is gone or not readable (e.g. permissions)
            // does not come back by waiting
            if (true !== is_readable($file) || true === is_dir($file)) {
                return false;
            }

            $content = @file_get_contents($file);

            if (false !== $content) {
                return $content;
            }

            clearstatcache(true, $file);
            usleep(1000);
        }

        return false; // @codeCoverageIgnore
    }

    /**
     * Changes the name of the file without
     * touching the extension.
     *
     * @param bool $overwrite Force overwrite existing files
     */
    public static function rename(string $file, string $newName, bool $overwrite = false): string|false
    {
        // create the new name
        $name = static::safeName(basename($newName));

        // overwrite the root
        $newRoot = rtrim(dirname($file).'/'.$name.'.'.F::extension($file), '.');

        // nothing has changed
        if ($newRoot === $file) {
            return $newRoot;
        }

        if (true !== F::move($file, $newRoot, $overwrite)) {
            return false;
        }

        return $newRoot;
    }

    /**
     * Returns the absolute path to the file if the file can be found.
     *
     * @throws \Exception
     */
    public static function realpath(string $file, ?string $in = null): string
    {
        $realpath = realpath($file);

        if (false === $realpath || false === is_file($realpath)) {
            throw new \Exception(sprintf('The file does not exist at the given path: "%s"', $file));
        }

        if (null !== $in) {
            $parent = realpath($in);

            if (false === $parent || false === is_dir($parent)) {
                throw new \Exception(sprintf('The parent directory does not exist: "%s"', $in));
            }

            // Compare against the parent WITH a trailing separator so a sibling
            // directory that merely shares a name prefix (e.g. "/srv/templates"
            // vs "/srv/templates-private") cannot pass containment checks
            if (!str_starts_with($realpath, rtrim($parent, '/\\').DIRECTORY_SEPARATOR)) {
                throw new \Exception('The file is not within the parent directory');
            }
        }

        return $realpath;
    }

    /**
     * Returns the relative path of the file
     * starting after $in.
     *
     * @SuppressWarnings("PHPMD.CountInLoopExpression")
     */
    public static function relativepath(string $file, ?string $in = null): string
    {
        if (true === empty($in)) {
            return basename($file);
        }

        // windows
        $file = str_replace('\\', '/', $file);
        $in = str_replace('\\', '/', $in);

        // trim trailing slashes
        $file = rtrim($file, '/');
        $in = rtrim($in, '/');

        if (false === Str::contains($file, $in.'/')) {
            // make the paths relative by stripping what they have
            // in common and adding `../` tokens at the start
            $fileParts = explode('/', $file);
            $inParts = explode('/', $in);
            while (count($fileParts) && count($inParts) && ($fileParts[0] === $inParts[0])) {
                array_shift($fileParts);
                array_shift($inParts);
            }

            return str_repeat('../', count($inParts)).implode('/', $fileParts);
        }

        return '/'.Str::after($file, $in.'/');
    }

    /**
     * Deletes a file.
     *
     * <code>
     *
     * $remove = F::remove('test.txt');
     * if($remove) echo 'The file has been removed';
     *
     * </code>
     *
     * @param string $file The path for the file
     *
     * @throws \Throwable
     */
    public static function remove(string $file): bool
    {
        if (str_contains($file, '*')) {
            foreach (glob($file) as $f) {
                static::remove($f);
            }

            return true;
        }

        $file = realpath($file);
        if (false === is_string($file)) {
            return true;
        }

        return static::unlink($file);
    }

    /**
     * Sanitize a file's full name (filename and extension)
     * to strip unwanted special characters.
     *
     * <code>
     *
     * $safe = f::safeName('über genius.txt');
     * // safe will be ueber-genius.txt
     *
     * </code>
     *
     * @param string $string The file name
     */
    public static function safeName(string $string): string
    {
        $basename = static::safeBasename($string);
        $extension = static::safeExtension($string);

        // not empty(): an extension of "0" is still an extension
        if ('' !== $extension) {
            $extension = '.'.$extension;
        }

        return $basename.$extension;
    }

    /**
     * Sanitize a file's name (without extension).
     */
    public static function safeBasename(
        string $string,
        bool $extract = true,
    ): string {
        // extract only the name part from whole filename string
        if (true === $extract) {
            $string = static::name($string);
        }

        return Str::slug($string, '-', 'a-z0-9@._-');
    }

    /**
     * Sanitize a file's extension.
     */
    public static function safeExtension(
        string $string,
        bool $extract = true,
    ): string {
        // extract only the extension part from whole filename string
        if (true === $extract) {
            $string = static::extension($string);
        }

        return Str::slug($string);
    }

    /**
     * Confine an untrusted string to a single, safe filename.
     *
     * Unlike {@see safeName()}, which slugs a title into a *new* storage name
     * — lowercasing and collapsing to a strict charset — this leaves the name
     * intact and only makes it safe to use:
     *
     *  - any directory portion is stripped (`../../.env` becomes `.env`), so
     *    the result can never walk out of the directory it is joined to;
     *  - a lone `.` or `..` returns `''`, since neither names a file;
     *  - control characters, including CR/LF, are removed — a filename that
     *    reaches a `Content-Disposition` header must not carry them.
     *
     * Case and every other character are preserved, which is the whole point:
     * use this for a name that must *round-trip* — a token already written to
     * disk under this exact string, or a filename echoed back to the browser —
     * where slugging would break the disk lookup or mangle what the user sees.
     * Returns `''` when nothing usable survives, so callers can reject it.
     */
    public static function safeFilename(string $string): string
    {
        // Strip control characters first, so one adjacent to a separator
        // cannot survive into the basename below.
        $string = preg_replace('/[\x00-\x1F\x7F]/', '', trim($string)) ?? '';

        // Normalise Windows separators so a backslash cannot smuggle a
        // directory component past basename() on non-Windows hosts.
        $name = basename(str_replace('\\', '/', $string));

        return in_array($name, ['', '.', '..'], true) ? '' : $name;
    }

    /**
     * Tries to find similar or the same file by
     * building a glob based on the path.
     *
     * @return list<string>
     */
    public static function similar(string $path, string $pattern = '*'): array
    {
        $dir = dirname($path);
        $name = static::name($path);
        $extension = static::extension($path);
        $glob = $dir.'/'.$name.$pattern.'.'.$extension;

        // glob() returns false on error on some systems
        return glob($glob) ?: [];
    }

    /**
     * Returns the size of a file or an array of files.
     *
     * @param string|array $file file path or array of paths
     */
    public static function size(string|array $file): int
    {
        if (true === is_array($file)) {
            return array_reduce(
                $file,
                static fn ($total, $file) => $total + F::size($file),
                0
            );
        }

        if ($size = @filesize($file)) {
            return $size;
        }

        return 0;
    }

    /**
     * Categorize the file.
     *
     * @param string $file Either the file path or extension
     */
    public static function type(string $file): ?string
    {
        // the input is an extension itself (of any length, e.g. `woff2`)
        $type = static::extensionToType(strtolower($file));

        if (false !== $type) {
            return $type;
        }

        $extension = static::extension($file);

        if ('' === $extension || 'tmp' === $extension) {
            // detect the mime type first to get the most reliable extension
            $mime = static::mime($file);
            $extension = static::mimeToExtension($mime);
        }

        if (false === $extension) {
            return null;
        }

        return static::extensionToType($extension) ?: null;
    }

    /**
     * Returns all extensions of a given file type
     * or `null` if the file type is unknown.
     *
     * @return list<string>|null
     */
    public static function typeToExtensions(string $type): ?array
    {
        return static::$types[$type] ?? null;
    }

    /**
     * Ensures that a file or link is deleted (with race condition handling).
     */
    public static function unlink(string $file): bool
    {
        try {
            return unlink($file);
        } catch (\Throwable $e) {
            // Check if the error message indicates that the file or link was already deleted (race condition)
            if ($e instanceof \ErrorException && Str::endsWith($e->getMessage(), 'No such file or directory')) {
                // Consider it a success
                return true;
            }

            // Re-throw the exception if it's not the expected error
            throw $e;
        }
    }

    /**
     * Unzips a zip file.
     *
     * @throws \Exception
     */
    public static function unzip(string $file, string $to): bool
    {
        if (false === class_exists('ZipArchive')) {
            throw new \Exception('The ZipArchive class is not available');
        }

        $zip = new \ZipArchive();

        if (true === $zip->open($file)) {
            $zip->extractTo($to);
            $zip->close();

            return true;
        }

        return false;
    }

    /**
     * Serializes concurrent read-update-writes of a file by
     * holding an exclusive `flock` for the whole operation, so
     * that other writers (that lock the same way) cannot lose
     * each other's updates. The `$modifier` callback receives
     * the current file contents and must return the new contents
     * as a string; any other return value aborts the write.
     *
     * @param callable(string): mixed $modifier
     */
    public static function update(string $file, callable $modifier): bool
    {
        // never open stream wrappers (http://, phar://, php://, ...)
        if ('' === $file || true === str_contains($file, '://')) {
            return false;
        }

        // ensure the parent directory exists so `fopen('c+')`
        // can create the file if it does not yet exist
        if (false === Dir::make(dirname($file))) {
            return false; // @codeCoverageIgnore
        }

        // `c+` opens read/write, creates the file if missing,
        // and does NOT truncate, so we can read the existing
        // contents under the lock before rewriting
        $handle = @fopen($file, 'c+');

        if (false === $handle) {
            return false;
        }

        try {
            if (false === flock($handle, LOCK_EX)) {
                return false; // @codeCoverageIgnore
            }

            // treat an unreadable stream as empty so the
            // modifier is always handed a string
            $contents = stream_get_contents($handle);
            $new = $modifier(false === $contents ? '' : $contents);

            if (false === is_string($new)) {
                return false;
            }

            rewind($handle);
            ftruncate($handle, 0);

            if (false === fwrite($handle, $new)) {
                return false; // @codeCoverageIgnore
            }

            return fflush($handle);
        } finally {
            // `fclose()` releases the `flock()` automatically
            fclose($handle);
        }
    }

    /**
     * Returns the file as data uri.
     *
     * @param string $file The path for the file
     */
    public static function uri(string $file): string|false
    {
        if ($mime = static::mime($file)) {
            return 'data:'.$mime.';base64,'.static::base64($file);
        }

        return false;
    }

    /**
     * Creates a new file.
     *
     * @param string $file    The path for the new file
     * @param mixed  $content Either a string, an object or an array. Arrays and objects will be serialized.
     * @param bool   $append  true: append the content to an existing file if available. false: overwrite.
     *
     * @throws \Exception
     */
    public static function write(string $file, mixed $content, bool $append = false): bool
    {
        if (true === is_array($content) || true === is_object($content)) {
            $content = serialize($content);
        }

        $mode = true === $append ? FILE_APPEND | LOCK_EX : LOCK_EX;

        // if the parent directory does not exist, create it
        if (false === is_dir(dirname($file))) {
            if (false === Dir::make(dirname($file))) {
                return false;
            }
        }

        if (false === static::isWritable($file)) {
            throw new \Exception('The file "'.$file.'" is not writable');
        }

        return false !== file_put_contents($file, $content, $mode);
    }
}
