<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Toolkit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Toolkit\Dir;
use Spline\Framework\Toolkit\F;
use Spline\Framework\Toolkit\Str;

#[CoversClass(Dir::class)]
class DirTest extends TestCase
{
    public const FIXTURES = __DIR__.'/fixtures/dir';

    protected string $fixtures = __DIR__.'/fixtures/dir';
    protected string $tmp = __DIR__.'/tmp';
    protected string $moved = __DIR__.'/moved';

    public function tearDown(): void
    {
        Dir::remove($this->tmp);
        Dir::remove($this->moved);
    }

    /**
     * @param array<string, mixed> $items
     */
    protected function create(array $items, mixed ...$args): string
    {
        foreach ($items as $item) {
            $root = $this->tmp.'/'.$item;

            if ($extension = F::extension($item)) {
                F::write($root, '');
            } else {
                Dir::make($root);
            }
        }

        return $this->tmp;
    }

    public function testCopy(): void
    {
        $src = $this->fixtures.'/copy';
        $target = $this->tmp.'/copy';

        $result = Dir::copy($src, $target);

        $this->assertTrue($result);

        $this->assertFileExists($target.'/a.txt');
        $this->assertFileExists($target.'/subfolder/b.txt');
    }

    public function testCopyNonRecursive(): void
    {
        $src = $this->fixtures.'/copy';
        $target = $this->tmp.'/copy';

        $result = Dir::copy($src, $target, false);

        $this->assertTrue($result);

        $this->assertFileExists($target.'/a.txt');
        $this->assertFileDoesNotExist($target.'/subfolder/b.txt');
        $this->assertFileDoesNotExist($target.'/subfolder/.gitignore');
    }

    public function testCopyIgnore(): void
    {
        $src = $this->fixtures.'/copy';
        $target = $this->tmp.'/copy';

        $result = Dir::copy($src, $target, true, [$src.'/subfolder/b.txt']);

        $this->assertTrue($result);

        $this->assertFileExists($target.'/a.txt');
        $this->assertDirectoryExists($target.'/subfolder');
        $this->assertFileDoesNotExist($target.'/subfolder/b.txt');
        $this->assertFileDoesNotExist($target.'/subfolder/.gitignore');
    }

    public function testCopyMissingSource(): void
    {
        $this->expectException('Exception');
        $this->expectExceptionMessage('The directory "/does-not-exist" does not exist');

        $src = '/does-not-exist';
        $target = $this->tmp.'/copy';

        Dir::copy($src, $target);
    }

    public function testCopyExistingTarget(): void
    {
        $src = $this->fixtures.'/copy';
        $target = $this->fixtures.'/copy';

        $this->expectException('Exception');
        $this->expectExceptionMessage('The target directory "'.$target.'" exists');

        Dir::copy($src, $target);
    }

    public function testCopyInvalidTarget(): void
    {
        $src = $this->fixtures.'/copy';
        $target = '';

        $this->expectException('Exception');
        $this->expectExceptionMessage('The target directory "'.$target.'" could not be created');

        Dir::copy($src, $target);
    }

    public function testExists(): void
    {
        $this->assertFalse(Dir::exists($this->tmp));
        Dir::make($this->tmp);
        $this->assertTrue(Dir::exists($this->tmp));
    }

    public function testIndex(): void
    {
        Dir::make($dir = $this->tmp);
        Dir::make($this->tmp.'/sub');

        F::write($this->tmp.'/a.txt', 'test');
        F::write($this->tmp.'/b.txt', 'test');

        $expected = [
            'a.txt',
            'b.txt',
            'sub',
        ];

        $this->assertSame($expected, Dir::index($dir));
    }

    public function testIndexRecursive(): void
    {
        Dir::make($dir = $this->tmp);
        Dir::make($this->tmp.'/sub');
        Dir::make($this->tmp.'/sub/sub');

        F::write($this->tmp.'/a.txt', 'test');
        F::write($this->tmp.'/sub/b.txt', 'test');
        F::write($this->tmp.'/sub/sub/c.txt', 'test');

        $expected = [
            'a.txt',
            'sub',
            'sub/b.txt',
            'sub/sub',
            'sub/sub/c.txt',
        ];

        $this->assertSame($expected, Dir::index($dir, true));
    }

    public function testIndexIgnore(): void
    {
        Dir::$ignore = ['z.txt'];

        Dir::make($dir = $this->tmp);
        Dir::make($this->tmp.'/sub');
        Dir::make($this->tmp.'/sub/sub');

        F::write($this->tmp.'/a.txt', 'test');
        F::write($this->tmp.'/d.txt', 'test');
        F::write($this->tmp.'/z.txt', 'test');
        F::write($this->tmp.'/sub/a.txt', 'test');
        F::write($this->tmp.'/sub/b.txt', 'test');
        F::write($this->tmp.'/sub/sub/a.txt', 'test');
        F::write($this->tmp.'/sub/sub/c.txt', 'test');

        // only global static $ignore
        $this->assertSame([
            'a.txt',
            'd.txt',
            'sub',
            'sub/a.txt',
            'sub/b.txt',
            'sub/sub',
            'sub/sub/a.txt',
            'sub/sub/c.txt',
        ], Dir::index($dir, true));
    }

    public function testIsWritable(): void
    {
        Dir::make($this->tmp);

        $this->assertSame(is_writable($this->tmp), Dir::isWritable($this->tmp));
    }

    public function testMake(): void
    {
        $this->assertTrue(Dir::make($this->tmp));
        $this->assertFalse(Dir::make(''));
    }

    public function testModified(): void
    {
        Dir::make($this->tmp);

        $this->assertIsInt(Dir::modified($this->tmp));
    }

    public function testMove(): void
    {
        Dir::make($this->tmp);

        $this->assertTrue(Dir::move($this->tmp, $this->moved));
    }

    public function testMoveNonExisting(): void
    {
        $this->assertFalse(Dir::move('/does-not-exist', $this->moved));
    }

    public function testLink(): void
    {
        $source = $this->tmp.'/source';
        $link = $this->tmp.'/link';

        Dir::make($source);

        $this->assertTrue(Dir::link($source, $link));
        $this->assertTrue(is_link($link));
    }

    public function testLinkExistingLink(): void
    {
        $source = $this->tmp.'/source';
        $link = $this->tmp.'/link';

        Dir::make($source);
        Dir::link($source, $link);

        $this->assertTrue(Dir::link($source, $link));
    }

    public function testLinkWithoutSource(): void
    {
        $source = $this->tmp.'/source';
        $link = $this->tmp.'/link';

        $this->expectExceptionMessage('Expection');
        $this->expectExceptionMessage('The directory "'.$source.'" does not exist and cannot be linked');

        Dir::link($source, $link);
    }

    public function testRead(): void
    {
        Dir::make($this->tmp);

        touch($this->tmp.'/a.jpg');
        touch($this->tmp.'/b.jpg');
        touch($this->tmp.'/c.jpg');

        // relative
        $files = Dir::read($this->tmp);
        $expected = [
            'a.jpg',
            'b.jpg',
            'c.jpg',
        ];

        $this->assertSame($expected, $files);

        // absolute
        $files = Dir::read($this->tmp, null, true);
        $expected = [
            $this->tmp.'/a.jpg',
            $this->tmp.'/b.jpg',
            $this->tmp.'/c.jpg',
        ];

        $this->assertSame($expected, $files);

        // ignore
        $files = Dir::read($this->tmp, ['a.jpg']);
        $expected = [
            'b.jpg',
            'c.jpg',
        ];

        $this->assertSame($expected, $files);
    }

    public function testRemove(): void
    {
        Dir::make($this->tmp);

        $this->assertDirectoryExists($this->tmp);
        $this->assertTrue(Dir::remove($this->tmp));
        $this->assertDirectoryDoesNotExist($this->tmp);
    }

    public function testIsReadable(): void
    {
        Dir::make($this->tmp);

        $this->assertSame(is_readable($this->tmp), Dir::isReadable($this->tmp));
    }

    public function testReadDirsAndFiles(): void
    {
        Dir::make($root = $this->fixtures.'/dirs');
        Dir::make($root.'/a');
        Dir::make($root.'/b');
        Dir::make($root.'/c');

        touch($root.'/a.txt');
        touch($root.'/b.jpg');
        touch($root.'/c.doc');

        $any = Dir::read($root);
        $expected = ['a', 'a.txt', 'b', 'b.jpg', 'c', 'c.doc'];

        $this->assertSame($any, $expected);

        // relative dirs
        $dirs = Dir::dirs($root);
        $expected = ['a', 'b', 'c'];

        $this->assertSame($expected, $dirs);

        // absolute dirs
        $dirs = Dir::dirs($root, null, true);
        $expected = [
            $root.'/a',
            $root.'/b',
            $root.'/c',
        ];

        $this->assertSame($expected, $dirs);

        // relative files
        $files = Dir::files($root);
        $expected = ['a.txt', 'b.jpg', 'c.doc'];

        $this->assertSame($expected, $files);

        // absolute files
        $files = Dir::files($root, null, true);
        $expected = [
            $root.'/a.txt',
            $root.'/b.jpg',
            $root.'/c.doc',
        ];

        $this->assertSame($expected, $files);

        Dir::remove($root);
    }

    public function testSize(): void
    {
        Dir::make($this->tmp);

        F::write($this->tmp.'/testfile-1.txt', Str::random(5));
        F::write($this->tmp.'/testfile-2.txt', Str::random(5));
        F::write($this->tmp.'/testfile-3.txt', Str::random(5));

        $this->assertSame(15, Dir::size($this->tmp));
        $this->assertSame(15, Dir::size($this->tmp, false));
        $this->assertSame('15 B', Dir::niceSize($this->tmp));

        Dir::remove($this->tmp);
    }

    public function testSizeWithNestedFolders(): void
    {
        Dir::make($this->tmp);
        Dir::make($this->tmp.'/sub');
        Dir::make($this->tmp.'/sub/sub');

        F::write($this->tmp.'/testfile-1.txt', Str::random(5));
        F::write($this->tmp.'/sub/testfile-2.txt', Str::random(5));
        F::write($this->tmp.'/sub/sub/testfile-3.txt', Str::random(5));

        $this->assertSame(15, Dir::size($this->tmp));
        $this->assertSame('15 B', Dir::niceSize($this->tmp));

        Dir::remove($this->tmp);
    }

    public function testSizeOfNonExistingDir(): void
    {
        $this->assertFalse(Dir::size('/does-not-exist'));
    }

    public function testWasModifiedAfter(): void
    {
        $time = time();

        Dir::make($this->tmp);
        Dir::make($this->tmp.'/sub');
        F::write($this->tmp.'/sub/test.txt', 'foo');

        // the modification time of the folder is already later
        // than the given time
        $this->assertTrue(Dir::wasModifiedAfter($this->tmp, $time - 10));

        // ensure that the modified times are consistent
        // to make the test more reliable
        touch($this->tmp, $time);
        touch($this->tmp.'/sub', $time);
        touch($this->tmp.'/sub/test.txt', $time);

        $this->assertFalse(Dir::wasModifiedAfter($this->tmp, $time));

        touch($this->tmp.'/sub/test.txt', $time + 1);

        $this->assertTrue(Dir::wasModifiedAfter($this->tmp, $time));

        touch($this->tmp.'/sub', $time + 1);
        touch($this->tmp.'/sub/test.txt', $time);

        $this->assertTrue(Dir::wasModifiedAfter($this->tmp, $time));

        // sanity check
        touch($this->tmp.'/sub', $time);

        $this->assertFalse(Dir::wasModifiedAfter($this->tmp, $time));
    }

    public function testExistsInParent(): void
    {
        Dir::make($this->tmp.'/site/content');
        Dir::make($this->tmp.'/site2');

        $this->assertTrue(Dir::exists($this->tmp.'/site/content', $this->tmp.'/site'));
        $this->assertFalse(Dir::exists($this->tmp.'/site2', $this->tmp.'/site'));
        $this->assertFalse(Dir::exists($this->tmp.'/site/missing', $this->tmp.'/site'));
    }

    public function testRealpath(): void
    {
        Dir::make($this->tmp.'/a/b');

        $this->assertSame(realpath($this->tmp.'/a/b'), Dir::realpath($this->tmp.'/a/../a/b'));
        $this->assertSame(realpath($this->tmp.'/a/b'), Dir::realpath($this->tmp.'/a/b', $this->tmp.'/a'));
        $this->assertSame(realpath($this->tmp.'/a/b'), Dir::realpath($this->tmp.'/a/b', $this->tmp.'/a/'));
    }

    public function testRealpathMissingDirectory(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The directory does not exist at the given path');

        Dir::realpath($this->tmp.'/does-not-exist');
    }

    public function testRealpathOfAFile(): void
    {
        F::write($file = $this->tmp.'/file.txt', 'a');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The directory does not exist at the given path');

        Dir::realpath($file);
    }

    public function testRealpathMissingParent(): void
    {
        Dir::make($this->tmp);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The parent directory does not exist');

        Dir::realpath($this->tmp, $this->tmp.'/does-not-exist');
    }

    public function testRealpathRejectsSiblingWithSamePrefix(): void
    {
        Dir::make($this->tmp.'/site');
        Dir::make($this->tmp.'/site2');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The directory is not within the parent directory');

        Dir::realpath($this->tmp.'/site2', $this->tmp.'/site');
    }

    public function testRealpathRejectsTheParentItself(): void
    {
        Dir::make($this->tmp.'/site');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The directory is not within the parent directory');

        Dir::realpath($this->tmp.'/site', $this->tmp.'/site');
    }

    public function testRealpathRejectsTraversalOutOfTheParent(): void
    {
        Dir::make($this->tmp.'/site');
        Dir::make($this->tmp.'/other');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The directory is not within the parent directory');

        Dir::realpath($this->tmp.'/site/../other', $this->tmp.'/site');
    }

    public function testMakeWithEmptyPath(): void
    {
        $this->assertFalse(Dir::make(''));
    }

    public function testMakeDirectoryNamedZero(): void
    {
        $cwd = getcwd();
        $this->assertIsString($cwd);
        Dir::make($this->tmp);
        chdir($this->tmp);

        try {
            $this->assertTrue(Dir::make('0'));
            $this->assertDirectoryExists($this->tmp.'/0');
        } finally {
            chdir($cwd);
        }
    }

    public function testModifiedWithFormat(): void
    {
        Dir::make($this->tmp);
        touch($this->tmp, $time = 1700000000);

        $this->assertSame(date('Y', $time), Dir::modified($this->tmp, 'Y', 'date'));
    }

    public function testRemoveNestedContentsLeavesNothingBehind(): void
    {
        Dir::make($this->tmp.'/target/sub/deeper');
        F::write($this->tmp.'/target/a.txt', 'a');
        F::write($this->tmp.'/target/sub/b.txt', 'b');
        F::write($this->tmp.'/target/sub/deeper/.hidden', 'c');

        $this->assertTrue(Dir::remove($this->tmp.'/target'));
        $this->assertDirectoryDoesNotExist($this->tmp.'/target');

        // the temporary rename target is cleaned up as well
        $this->assertSame([], glob($this->tmp.'/.remove-*'));
        $this->assertSame([], Dir::read($this->tmp, []));
    }

    public function testRemoveASymlinkToADirectoryRemovesOnlyTheLink(): void
    {
        Dir::make($this->tmp.'/real');
        F::write($this->tmp.'/real/keep.txt', 'keep');
        symlink($this->tmp.'/real', $this->tmp.'/link');

        $this->assertTrue(Dir::remove($this->tmp.'/link'));
        $this->assertFalse(is_link($this->tmp.'/link'));
        $this->assertFileExists($this->tmp.'/real/keep.txt');
    }

    public function testRemoveDoesNotFollowSymlinksInside(): void
    {
        Dir::make($this->tmp.'/outside');
        F::write($this->tmp.'/outside/keep.txt', 'keep');
        Dir::make($this->tmp.'/target');
        symlink($this->tmp.'/outside', $this->tmp.'/target/link');

        $this->assertTrue(Dir::remove($this->tmp.'/target'));
        $this->assertDirectoryDoesNotExist($this->tmp.'/target');
        $this->assertFileExists($this->tmp.'/outside/keep.txt');
    }

    public function testRemoveInPlaceWhenTheParentIsNotWritable(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('root ignores directory permissions');
        }

        Dir::make($this->tmp.'/locked/target/sub');
        F::write($this->tmp.'/locked/target/sub/a.txt', 'a');

        // the directory itself stays writable, so its contents can be
        // removed, but it cannot be renamed nor rmdir()ed
        chmod($this->tmp.'/locked', 0o555);

        try {
            $this->assertFalse(Dir::remove($this->tmp.'/locked/target'));
            $this->assertDirectoryExists($this->tmp.'/locked/target');
            $this->assertSame([], Dir::read($this->tmp.'/locked/target', []));
            $this->assertSame(['target'], Dir::read($this->tmp.'/locked', []));
        } finally {
            chmod($this->tmp.'/locked', 0o755);
        }
    }
}
