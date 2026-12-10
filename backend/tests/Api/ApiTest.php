<?php
declare(strict_types=1);

namespace App\Tests\Api;

use App\App;
use App\Http\FileCache;
use App\Tests\Support\ReplayHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The whole API wired as in production, against recorded ČÚZK answers. The expected bodies in tests/fixtures/expected
 * were taken from the live API before the backend was split into classes, so these tests pin its behaviour.
 */
final class ApiTest extends TestCase
{
    private ReplayHttpClient $http;

    protected function setUp(): void
    {
        $this->http = ReplayHttpClient::fromFixtures();
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function answers(): iterable
    {
        yield 'parcel with a building' => ['/api/parcel', ['ku' => '727415', 'cislo' => '1361/4'], 'parcel-zizkov-1361-4'];
        yield 'parcel in protected areas' => ['/api/parcel-at', ['lat' => '49.373', 'lng' => '16.729'], 'parcel-at-macocha'];
        yield 'memorial tree' => ['/api/parcel-at', ['lat' => '50.19758048375496', 'lng' => '15.942626810518039'], 'parcel-at-zizkuv-dub'];
        yield 'search by place and number' => ['/api/search', ['q' => 'jilem 53/3'], 'search-jilem-53-3'];
        yield 'search by abbreviated street' => ['/api/search', ['q' => 'Václavské nám. 68'], 'search-vaclavske-nam-68'];
        yield 'search by cadastral area' => ['/api/search', ['q' => 'Vinoh'], 'search-vinoh'];
        yield 'WFS parcels in a viewport' => ['/api/parcels', ['bbox' => '14.4512,50.0836,14.4515,50.0838'], 'parcels-bbox'];
    }

    #[DataProvider('answers')]
    public function testAnswersMatchTheRecordedApi(string $path, array $query, string $expected): void
    {
        $response = $this->router()->handle('GET', $path, $query);

        self::assertSame(200, $response->status);
        self::assertSame('public, max-age=3600', $response->cacheControl);
        self::assertEquals(self::expected($expected), json_decode($response->json(), true));
    }

    public function testParcelDetailFetchesIndependentLookupsTogether(): void
    {
        $this->router()->handle('GET', '/api/parcel', ['ku' => '727415', 'cislo' => '1361/4']);

        // parcel, its code lists, then [cadastral area, buildings, protected areas] in one batch,
        // [municipality, addresses, part of municipality, city district], building code lists, streets.
        self::assertSame([1, 1, 3, 4, 1, 1], $this->http->batchSizes);
    }

    public function testUnknownParcelIs404(): void
    {
        $response = $this->router()->handle('GET', '/api/parcel', ['ku' => '727415', 'cislo' => '99999/9']);

        self::assertSame(404, $response->status);
        self::assertSame(['error' => 'Parcela nenalezena'], $response->body);
        self::assertSame('no-store', $response->cacheControl);
    }

    private function router(): \App\Api\Router
    {
        return App::router($this->http, FileCache::disabled());
    }

    private static function expected(string $name): array
    {
        $file = dirname(__DIR__) . "/fixtures/expected/$name.json";
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
