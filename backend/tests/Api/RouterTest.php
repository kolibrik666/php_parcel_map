<?php
declare(strict_types=1);

namespace App\Tests\Api;

use App\Api\Route;
use App\Api\Router;
use App\Http\RateLimiter;
use App\Http\UpstreamUnavailable;
use App\Ruian\ParcelNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testPassesTheQueryAndMarksTheAnswerCacheable(): void
    {
        $router = new Router(['GET /echo' => new Route(fn(array $q) => ['got' => $q['x']], 3600)]);

        $response = $router->handle('GET', '/echo', ['x' => 'ž']);

        self::assertSame(200, $response->status);
        self::assertSame('{"got":"ž"}', $response->json());
        self::assertSame('public, max-age=3600', $response->cacheControl);
    }

    public function testRoutesWithoutMaxAgeAreNotCached(): void
    {
        $router = new Router(['GET /health' => new Route(fn() => ['status' => 'ok'], 0)]);

        self::assertSame('no-store', $router->handle('GET', '/health', [])->cacheControl);
    }

    public function testUnknownRouteOrMethodIs404(): void
    {
        $router = new Router(['GET /a' => new Route(fn() => [], 0)]);

        self::assertSame(404, $router->handle('GET', '/b', [])->status);
        self::assertSame(404, $router->handle('POST', '/a', [])->status);
    }

    public function testAClientOverTheLimitGets429WithRetryAfter(): void
    {
        $dir = sys_get_temp_dir() . '/parcel_map_router_limit_' . bin2hex(random_bytes(4));
        $router = new Router(['GET /x' => new Route(fn() => ['ok' => true], 3600)], RateLimiter::inDirectory($dir, 1, 60));

        $first = $router->handle('GET', '/x', [], '1.2.3.4');
        $second = $router->handle('GET', '/x', [], '1.2.3.4');
        array_map('unlink', glob("$dir/*") ?: []);
        rmdir($dir);

        self::assertSame(200, $first->status);
        self::assertSame(429, $second->status);
        self::assertSame('no-store', $second->cacheControl);
        self::assertGreaterThan(0, (int) $second->headers['Retry-After']);
    }

    /** @return iterable<string, array{\Throwable, int, string}> */
    public static function failures(): iterable
    {
        yield 'bad input' => [new \InvalidArgumentException('Neplatný dotaz'), 400, 'Neplatný dotaz'];
        yield 'not found' => [new ParcelNotFound(), 404, 'Parcela nenalezena'];
        yield 'ČÚZK down' => [new UpstreamUnavailable('Služba ČÚZK neodpovídá'), 502, 'Služba ČÚZK neodpovídá'];
        yield 'bug' => [new \TypeError('secret internals'), 500, 'Interní chyba serveru'];
    }

    #[DataProvider('failures')]
    public function testMapsExceptionsToStatusCodes(\Throwable $error, int $status, string $message): void
    {
        $router = new Router(['GET /x' => new Route(fn() => throw $error, 3600)]);
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'); // the 500 case logs on purpose

        $response = $router->handle('GET', '/x', []);

        self::assertSame($status, $response->status);
        self::assertSame(['error' => $message], $response->body);
        self::assertSame('no-store', $response->cacheControl);
    }
}
