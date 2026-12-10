<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\FileCache;
use PHPUnit\Framework\TestCase;

final class FileCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/parcel_map_cache_test_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("$this->dir/*") ?: []);
        @rmdir($this->dir);
    }

    public function testStoresValuesUntilTheyExpire(): void
    {
        $cache = FileCache::inDirectory($this->dir, 60);
        $cache->set('abc', '{"a":1}');

        self::assertSame('{"a":1}', $cache->get('abc'));
        self::assertNull($cache->get('missing'));

        touch("$this->dir/abc.cache", time() - 61);
        self::assertNull($cache->get('abc'));
    }

    public function testCreatesItsFolder(): void
    {
        FileCache::inDirectory($this->dir, 60);

        self::assertDirectoryExists($this->dir);
    }

    public function testPruneDeletesOnlyExpiredEntries(): void
    {
        $cache = FileCache::inDirectory($this->dir, 60);
        $cache->set('old', 'x');
        $cache->set('new', 'y');
        touch("$this->dir/old.cache", time() - 61);

        $cache->prune();

        self::assertFileDoesNotExist("$this->dir/old.cache");
        self::assertSame('y', $cache->get('new'));
    }

    public function testAFolderThatCannotBeCreatedDisablesTheCacheInsteadOfFailing(): void
    {
        touch($this->dir); // a file where the folder should be

        $cache = FileCache::inDirectory("$this->dir/cache", 60);
        $cache->set('abc', 'x');

        self::assertNull($cache->get('abc'));
        unlink($this->dir);
    }

    public function testRejectsKeysThatAreNotFileSafe(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FileCache::inDirectory($this->dir, 60)->get('../escape');
    }
}
