<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

use Exception;

/**
 * The `Dir` class provides methods
 * for dealing with directories on the
 * file system level, like creating,
 * listing, moving, copying or
 * evaluating directories etc.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @license   https://opensource.org/licenses/MIT
 */
class Dir
{
    /**
     * Ignore when scanning directories.
     *
     * @var list<string>
     */
    public static array $ignore = [
        '.',
        '..',
        '.DS_Store',
        '.gitignore',
        '.git',
        '.svn',
        '.htaccess',
        'Thumb.db',
        '@eaDir',
    ];

    public static string $numSeparator = '_';

    /**
     * Copy the directory to a new destination.
     *
     * @param array|false $ignore List of full paths to skip during copying
     *                            or `false` to copy all files, including
     *                            those listed in `Dir::$ignore`
     */
    public static function copy(
        string $dir,
        string $target,
        bool $recursive = true,
        array|false $ignore = [],
    ): bool {
        if (false === is_dir($dir)) {
            throw new \RuntimeException('The directory "'.$dir.'" does not exist');
        }

        if (true === is_dir($target)) {
            throw new \RuntimeException('The target directory "'.$target.'" exists');
        }

        if (true !== static::make($target)) {
            throw new \RuntimeException('The target directory "'.$target.'" could not be created');
        }

        foreach (static::read($dir, false === $ignore ? [] : null) as $name) {
            $root = $dir.'/'.$name;

            if (
                true === is_array($ignore)
                && true === in_array($root, $ignore)
            ) {
                continue;
            }

            if (true === is_dir($root)) {
                if (true === $recursive) {
                    static::copy($root, $target.'/'.$name, true, $ignore);
                }
            } else {
                F::copy($root, $target.'/'.$name);
            }
        }

        return true;
    }

    /**
     * Get all subdirectories.
     *
     * @return list<string>
     */
    public static function dirs(
        string $dir,
        ?array $ignore = null,
        bool $absolute = false,
    ): array {
        $scan = static::read($dir, $ignore, true);
        $result = array_values(array_filter($scan, 'is_dir'));

        if (true !== $absolute) {
            $result = array_map('basename', $result);
        }

        return $result;
    }

    /**
     * Checks if the directory exists on disk; with `$in`,
     * also checks that it is located within that parent directory.
     */
    public static function exists(string $dir, ?string $in = null): bool
    {
        if (null === $in) {
            return true === is_dir($dir);
        }

        try {
            static::realpath($dir, $in);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Get all files.
     *
     * @return list<string>
     */
    public static function files(
        string $dir,
        ?array $ignore = null,
        bool $absolute = false,
    ): array {
        $scan = static::read($dir, $ignore, true);
        $result = array_values(array_filter($scan, 'is_file'));

        if (true !== $absolute) {
            $result = array_map('basename', $result);
        }

        return $result;
    }

    /**
     * Read the directory and all subdirectories.
     *
     * @todo Remove support for `$ignore = null` in a major release
     *
     * @param array|false|null $ignore Array of absolut file paths;
     *                                 `false` to disable `Dir::$ignore` list
     *                                 (passing null is deprecated)
     *
     * @return list<string>
     */
    public static function index(
        string $dir,
        bool $recursive = false,
        array|false|null $ignore = [],
        ?string $path = null,
    ): array {
        $result = [];
        $dir = realpath($dir);
        $items = static::read($dir, false === $ignore ? [] : null);

        foreach ($items as $item) {
            $root = $dir.'/'.$item;

            if (
                true === is_array($ignore)
                && true === in_array($root, $ignore)
            ) {
                continue;
            }

            $entry = null !== $path ? $path.'/'.$item : $item;
            $result[] = $entry;

            if (true === $recursive && true === is_dir($root)) {
                $result = array_merge($result, static::index($root, true, $ignore, $entry));
            }
        }

        return $result;
    }

    /**
     * Checks if the folder has any contents.
     */
    public static function isEmpty(string $dir): bool
    {
        return 0 === count(static::read($dir));
    }

    /**
     * Checks if the directory is readable.
     */
    public static function isReadable(string $dir): bool
    {
        return is_readable($dir);
    }

    /**
     * Checks if the directory is writable.
     */
    public static function isWritable(string $dir): bool
    {
        return is_writable($dir);
    }

    /**
     * Create a (symbolic) link to a directory.
     *
     * @throws \Exception
     */
    public static function link(string $source, string $link): bool
    {
        static::make(dirname($link), true);

        if (true === is_dir($link)) {
            return true;
        }

        if (false === is_dir($source)) {
            throw new \RuntimeException(sprintf('The directory "%s" does not exist and cannot be linked', $source));
        }

        try {
            return true === symlink($source, $link);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Creates a new directory.
     *
     * @param string $dir       The path for the new directory
     * @param bool   $recursive Create all parent directories, which don't exist
     *
     * @return bool True: the dir has been created, false: creating failed
     *
     * @throws \Exception If a file with the provided path already exists or the parent directory is not writable
     */
    public static function make(string $dir, bool $recursive = true): bool
    {
        // not empty(): a directory named "0" is a valid path
        if ('' === $dir) {
            return false;
        }

        if (is_dir($dir)) {
            return true;
        }

        if (is_file($dir)) {
            throw new \RuntimeException(sprintf('A file with the name "%s" already exists', $dir));
        }

        $parent = dirname($dir);

        if ($recursive && !is_dir($parent)) {
            static::make($parent, true);
        }

        if (!is_writable($parent)) {
            throw new \RuntimeException(sprintf('The directory "%s" cannot be created', $dir));
        }

        try {
            return mkdir($dir);
        } catch (\Exception $e) {
            // Check if the error message indicates that the directory was already created (race condition)
            if (Str::endsWith($e->getMessage(), 'File exists')) {
                // Consider it a success
                return true;
            }

            // Re-throw the exception if it's not the expected error
            throw $e;
        }
    }

    /**
     * Recursively check when the dir and all
     * subfolders have been modified for the last time.
     *
     * @param string $dir The path of the directory
     *
     * @return ($format is null ? int : string|false)
     */
    public static function modified(string $dir, ?string $format = null, ?string $handler = null): int|string|false
    {
        $modified = filemtime($dir);
        $items = static::read($dir);

        foreach ($items as $item) {
            if (true === is_file($dir.'/'.$item)) {
                $newModified = filemtime($dir.'/'.$item);
            } else {
                $newModified = static::modified($dir.'/'.$item);
            }

            $modified = ($newModified > $modified) ? $newModified : $modified;
        }

        return Str::date($modified, $format, $handler);
    }

    /**
     * Moves a directory to a new location.
     *
     * @param string $old The current path of the directory
     * @param string $new The desired path where the dir should be moved to
     *
     * @return bool true: the directory has been moved, false: moving failed
     */
    public static function move(string $old, string $new): bool
    {
        if ($old === $new) {
            return true;
        }

        if (false === is_dir($old) || true === is_dir($new)) {
            return false;
        }

        if (true !== static::make(dirname($new), true)) {
            throw new \RuntimeException('The parent directory cannot be created');
        }

        return rename($old, $new);
    }

    /**
     * Returns a nicely formatted size of all the contents of the folder.
     *
     * @param string            $dir    The path of the directory
     * @param string|false|null $locale Locale for number formatting,
     *                                  `null` for the current locale,
     *                                  `false` to disable number formatting
     */
    public static function niceSize(
        string $dir,
        string|false|null $locale = null,
    ): string {
        return F::niceSize(static::size($dir), $locale);
    }

    /**
     * Reads all files from a directory and returns them as an array.
     * It skips unwanted invisible stuff.
     *
     * @param string $dir      The path of directory
     * @param array  $ignore   Optional array with filenames, which should be ignored
     * @param bool   $absolute If true, the full path for each item will be returned
     *
     * @return list<string> An array of filenames
     */
    public static function read(
        string $dir,
        ?array $ignore = null,
        bool $absolute = false,
    ): array {
        if (false === is_dir($dir)) {
            return [];
        }

        // create the ignore pattern
        $ignore ??= static::$ignore;
        $ignore = array_merge($ignore, ['.', '..']);

        // scan for all files and dirs
        $result = array_values((array) array_diff(scandir($dir), $ignore));

        // add absolute paths
        if (true === $absolute) {
            $result = array_map(static fn ($item) => $dir.'/'.$item, $result);
        }

        return $result;
    }

    /**
     * Returns the absolute path to the directory if the directory can be found;
     * with `$in`, the directory must be located within that parent directory
     * (the parent itself does not count as being within itself).
     *
     * @throws \Exception
     */
    public static function realpath(string $dir, ?string $in = null): string
    {
        $realpath = realpath($dir);

        if (false === $realpath || false === is_dir($realpath)) {
            throw new \Exception(sprintf('The directory does not exist at the given path: "%s"', $dir));
        }

        if (null !== $in) {
            $parent = realpath($in);

            if (false === $parent || false === is_dir($parent)) {
                throw new \Exception(sprintf('The parent directory does not exist: "%s"', $in));
            }

            // Compare against the parent WITH a trailing separator so a sibling
            // directory that merely shares a name prefix (e.g. "/srv/site" vs
            // "/srv/site2") cannot pass the containment check
            if (!str_starts_with($realpath, rtrim($parent, '/\\').DIRECTORY_SEPARATOR)) {
                throw new \Exception('The directory is not within the parent directory');
            }
        }

        return $realpath;
    }

    /**
     * Removes a folder including all containing files and folders.
     */
    public static function remove(string $dir): bool
    {
        // A symlink is removed as a link: checked before realpath(), which
        // would resolve it and delete the target's contents instead.
        if (true === is_link($dir)) {
            return F::unlink($dir);
        }

        $dir = realpath($dir);

        if (false === $dir) {
            return true;
        }

        if (false === is_dir($dir)) {
            return true;
        }

        // Rename the directory to a hidden sibling before deleting it, so
        // concurrent processes writing new files between our scandir() and
        // rmdir() calls cannot make the removal fail: once renamed, the
        // original path is gone and concurrent writes land in a fresh
        // directory. It is never moved to the shared system
        // tmp dir; the sibling stays on the same filesystem and under the
        // same parent, and gets an unpredictable name.
        $tmp = dirname($dir).'/.remove-'.bin2hex(random_bytes(8));

        if (static::tryRename($dir, $tmp)) {
            try {
                static::removeRecursive($tmp);
            } catch (\Throwable $e) {
                static::tryRename($tmp, $dir);

                throw $e;
            }

            clearstatcache(true, $tmp);

            if (false === is_dir($tmp)) {
                return true;
            }

            // could not delete everything (e.g. permissions):
            // put what is left back where the caller expects it
            static::tryRename($tmp, $dir);

            return false;
        }

        // another process may have removed the directory in the
        // meantime, which PHP's stat cache doesn't know about yet
        $exists = static function () use ($dir): bool {
            clearstatcache(true, $dir);

            return is_dir($dir);
        };

        // Rename failed (e.g. parent not writable); remove in place and
        // retry to tolerate transient "directory not empty" errors
        // caused by concurrent writes.
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            if ($attempt > 0) {
                usleep(10_000);
            }

            if (false === $exists()) {
                return true;
            }

            static::removeRecursive($dir);
        }

        return false === $exists();
    }

    /**
     * Recursively removes all contents of a directory and then the directory
     * itself; a failing final rmdir() is suppressed so callers can check
     * whether the directory is gone and retry.
     */
    protected static function removeRecursive(string $dir): void
    {
        $items = @scandir($dir);

        if (false === $items) {
            return;
        }

        foreach ($items as $childName) {
            if (true === in_array($childName, ['.', '..'], true)) {
                continue;
            }

            $child = $dir.'/'.$childName;

            // symlinks are unlinked, never followed
            if (true === is_dir($child) && false === is_link($child)) {
                static::removeRecursive($child);
            } else {
                F::unlink($child);
            }
        }

        @rmdir($dir);
    }

    /**
     * Renames a path without emitting warnings; refuses to
     * replace anything that already exists at the target.
     */
    protected static function tryRename(string $from, string $to): bool
    {
        if (true === file_exists($to) || true === is_link($to)) {
            return false;
        }

        try {
            return true === @rename($from, $to);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Gets the size of the directory.
     *
     * @param string $dir       The path of the directory
     * @param bool   $recursive Include all subfolders and their files
     */
    public static function size(string $dir, bool $recursive = true): int|false
    {
        if (false === is_dir($dir)) {
            return false;
        }

        $size = 0;

        // read once and distinguish files from subdirs per entry
        // instead of scanning the directory twice via files() and dirs()
        foreach (static::read($dir, null, true) as $item) {
            if (true === is_dir($item)) {
                if (true === $recursive) {
                    $size += static::size($item);
                }

                continue;
            }

            $size += F::size($item);
        }

        return $size;
    }

    /**
     * Checks if the directory or any subdirectory has been
     * modified after the given timestamp.
     */
    public static function wasModifiedAfter(string $dir, int $time): bool
    {
        if (filemtime($dir) > $time) {
            return true;
        }

        $content = static::read($dir);

        foreach ($content as $item) {
            $subdir = $dir.'/'.$item;

            if (filemtime($subdir) > $time) {
                return true;
            }

            if (true === is_dir($subdir) && true === static::wasModifiedAfter($subdir, $time)) {
                return true;
            }
        }

        return false;
    }
}
