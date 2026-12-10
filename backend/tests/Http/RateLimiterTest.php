<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/parcel_map_limit_test_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("$this->dir/*") ?: []);
        @rmdir($this->dir);
    }

    public function testLetsThroughUpToTheLimitThenSaysHowLongToWait(): void
    {
        $limiter = RateLimiter::inDirectory($this->dir, 3, 60);

        self::assertNull($limiter->retryAfter('1.2.3.4', 1000));
        self::assertNull($limiter->retryAfter('1.2.3.4', 1001));
        self::assertNull($limiter->retryAfter('1.2.3.4', 1002));
        self::assertSame(50, $limiter->retryAfter('1.2.3.4', 1010));
    }

    public function testANewWindowStartsFromZero(): void
    {
        $limiter = RateLimiter::inDirectory($this->dir, 1, 60);
        $limiter->retryAfter('1.2.3.4', 1000);

        self::assertNotNull($limiter->retryAfter('1.2.3.4', 1059));
        self::assertNull($limiter->retryAfter('1.2.3.4', 1060));
    }

    public function testCountsEachClientOnItsOwn(): void
    {
        $limiter = RateLimiter::inDirectory($this->dir, 1, 60);
        $limiter->retryAfter('1.2.3.4', 1000);

        self::assertNull($limiter->retryAfter('5.6.7.8', 1000));
    }

    public function testStoresNoIpAddressInFileNames(): void
    {
        RateLimiter::inDirectory($this->dir, 1, 60)->retryAfter('1.2.3.4', 1000);

        self::assertSame([sha1('1.2.3.4') . '.hits'], array_map('basename', glob("$this->dir/*")));
    }

    public function testAFolderThatCannotBeCreatedTurnsTheLimitOff(): void
    {
        touch($this->dir); // a file where the folder should be

        $limiter = RateLimiter::inDirectory("$this->dir/limit", 1, 60);
        $limiter->retryAfter('1.2.3.4', 1000);

        self::assertNull($limiter->retryAfter('1.2.3.4', 1000));
        unlink($this->dir);
    }
}
