<?php
declare(strict_types=1);

namespace App\Api;

use App\Ruian\AddressSearch;
use App\Ruian\CadastralAreas;
use App\Ruian\ParcelNumber;
use App\Ruian\Parcels;
use App\Wfs\WfsParcels;

/** The /api endpoints. Each reads and validates its input; the work happens in the services. */
final readonly class ApiController
{
    private const CACHE_SECONDS = 3600; // cadastral data changes daily at most

    public function __construct(
        private Parcels $parcels,
        private CadastralAreas $cadastralAreas,
        private AddressSearch $addresses,
        private WfsParcels $wfs,
    ) {
    }

    /** @return array<string, Route> */
    public function routes(): array
    {
        return [
            'GET /api/health' => new Route(fn() => ['status' => 'ok'], 0),
            'GET /api/search' => new Route($this->search(...), self::CACHE_SECONDS),
            'GET /api/parcel' => new Route($this->parcel(...), self::CACHE_SECONDS),
            'GET /api/parcel-at' => new Route($this->parcelAt(...), self::CACHE_SECONDS),
            'GET /api/parcels' => new Route($this->parcelsInBbox(...), self::CACHE_SECONDS),
        ];
    }

    /**
     * ?q= autocomplete: parcels by place and number ("Jilem u Sedletína 53/3"), cadastral areas by name,
     * addresses by street and house number.
     */
    public function search(array $query): array
    {
        $q = trim((string) ($query['q'] ?? ''));
        if (strlen($q) < 2 || strlen($q) > 80 || !preg_match('/^[\p{L}\d .,\/-]+$/u', $q)) {
            throw new \InvalidArgumentException('Neplatný dotaz');
        }
        $parcels = preg_match('~^(.*?\p{L}.*?)\s+(' . ParcelNumber::PATTERN . ')$~iu', $q, $m)
            ? $this->parcels->find(trim($m[1]), $m[2])
            : [];
        return [
            'parcely' => $parcels,
            'ku' => $parcels ? [] : $this->cadastralAreas->search($q),
            // With a parcel hit, skip the slow whole-address fallback ("Korunní 10" still finds the street).
            'adresy' => strlen($q) < 3 ? [] : $this->addresses->search($q, prefixFallback: !$parcels),
        ];
    }

    /** ?ku=727164&cislo=1234/5 (also "st. 123") */
    public function parcel(array $query): array
    {
        $cadastralArea = filter_var($query['ku'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($cadastralArea === false) {
            throw new \InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
        }
        return $this->parcels->byNumber($cadastralArea, (string) ($query['cislo'] ?? ''));
    }

    /** ?lat=50.07&lng=14.43, the parcel under a map click */
    public function parcelAt(array $query): array
    {
        $lat = filter_var($query['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($query['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || $lat < 48 || $lat > 51.5 || $lng < 12 || $lng > 19) {
            throw new \InvalidArgumentException('Bod leží mimo Českou republiku');
        }
        return $this->parcels->at($lat, $lng);
    }

    /** ?bbox=minLon,minLat,maxLon,maxLat (WGS84), only small zoomed-in viewports */
    public function parcelsInBbox(array $query): array
    {
        return $this->wfs->inBbox(isset($query['bbox']) ? (string) $query['bbox'] : null);
    }
}
