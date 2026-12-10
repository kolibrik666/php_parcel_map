<?php
declare(strict_types=1);

namespace App;

use App\Api\ApiController;
use App\Api\Router;
use App\Http\CurlHttpClient;
use App\Http\FileCache;
use App\Http\HttpClient;
use App\Http\RateLimiter;
use App\Http\StreamHttpClient;
use App\Ruian\AddressSearch;
use App\Ruian\Buildings;
use App\Ruian\CadastralAreas;
use App\Ruian\Parcels;
use App\Ruian\ProtectedAreas;
use App\Ruian\RuianClient;
use App\Wfs\WfsParcels;

/** Composition root: the one place that creates the objects and wires them together. */
final class App
{
    /** How long ČÚZK answers are kept on disk: RÚIAN changes at most daily, and repeat views then skip ČÚZK. */
    public const CACHE_TTL_SECONDS = 6 * 3600;

    /** Requests per client and minute: far above a person typing and clicking (a parcel detail is 1 request). */
    public const RATE_LIMIT_PER_MINUTE = 120;

    /**
     * Tests pass a fake HttpClient and their own cache, and get no rate limit unless they pass one;
     * production (index.php) uses curl (if loaded), backend/var/cache and backend/var/ratelimit.
     */
    public static function router(?HttpClient $http = null, ?FileCache $cache = null, ?RateLimiter $limiter = null): Router
    {
        $http ??= extension_loaded('curl') ? new CurlHttpClient() : new StreamHttpClient();
        $cache ??= FileCache::inDirectory(dirname(__DIR__) . '/var/cache', self::CACHE_TTL_SECONDS);

        $ruian = new RuianClient($http, $cache);
        $cadastralAreas = new CadastralAreas($ruian);
        $controller = new ApiController(
            new Parcels($ruian, $cadastralAreas, new Buildings($ruian), new ProtectedAreas()),
            $cadastralAreas,
            new AddressSearch($ruian),
            new WfsParcels($http),
        );
        return new Router($controller->routes(), $limiter);
    }
}
