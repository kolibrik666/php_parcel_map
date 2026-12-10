<?php
declare(strict_types=1);

namespace App\Wfs;

use App\Http\HttpClient;
use App\Http\Request;
use App\Http\UpstreamUnavailable;

/**
 * Parcels in a small map viewport from the ČÚZK INSPIRE WFS (cp:CadastralParcel), as GeoJSON. The WFS knows only
 * number, cadastral area, area and ID, so each feature links to Nahlížení do KN for the rest.
 * In EPSG:4326 the WFS uses lat, lon axis order, for the request bbox and gml:posList alike; GeoJSON needs lon, lat.
 */
final readonly class WfsParcels
{
    private const URL = 'https://services.cuzk.cz/wfs/inspire-cp-wfs.asp';
    private const CRS_4326 = 'urn:ogc:def:crs:EPSG::4326';
    /** Largest allowed viewport (lon span, lat span) in degrees; parcels load only when zoomed in. */
    private const MAX_BBOX_DEG = [0.006, 0.004];
    private const NS = [
        'cp' => 'http://inspire.ec.europa.eu/schemas/cp/4.0',
        'gml' => 'http://www.opengis.net/gml/3.2',
        'base' => 'http://inspire.ec.europa.eu/schemas/base/3.3',
    ];

    public function __construct(private HttpClient $http)
    {
    }

    /** @param ?string $bbox "minLon,minLat,maxLon,maxLat" in WGS84 */
    public function inBbox(?string $bbox): array
    {
        [$minLon, $minLat, $maxLon, $maxLat] = self::parseBbox($bbox);
        $url = self::URL . '?' . http_build_query([
            'service' => 'WFS',
            'version' => '2.0.0',
            'request' => 'GetFeature',
            'typeNames' => 'cp:CadastralParcel',
            'srsName' => self::CRS_4326,
            'bbox' => "$minLat,$minLon,$maxLat,$maxLon," . self::CRS_4326,
        ]);
        $gml = $this->http->sendAll([new Request($url)])[0];
        if ($gml === null || !str_contains($gml, 'FeatureCollection')) {
            throw new UpstreamUnavailable('ČÚZK WFS request failed');
        }
        return self::toGeoJson($gml);
    }

    /**
     * Parses "minLon,minLat,maxLon,maxLat" and checks it is a small, valid viewport.
     * @return array{float, float, float, float}
     */
    public static function parseBbox(?string $raw): array
    {
        $parts = explode(',', (string) $raw);
        if (count($parts) !== 4 || array_filter($parts, fn($p) => !is_numeric(trim($p)))) {
            throw new \InvalidArgumentException('bbox must be minLon,minLat,maxLon,maxLat');
        }
        [$minLon, $minLat, $maxLon, $maxLat] = array_map('floatval', $parts);
        if ($minLon >= $maxLon || $minLat >= $maxLat
            || $minLon < -180 || $maxLon > 180 || $minLat < -90 || $maxLat > 90) {
            throw new \InvalidArgumentException('bbox has invalid bounds');
        }
        if ($maxLon - $minLon > self::MAX_BBOX_DEG[0] || $maxLat - $minLat > self::MAX_BBOX_DEG[1]) {
            throw new \InvalidArgumentException('bbox too large, zoom in');
        }
        return [$minLon, $minLat, $maxLon, $maxLat];
    }

    /** A WFS GetFeature response of cp:CadastralParcel as a GeoJSON FeatureCollection. */
    public static function toGeoJson(string $gml): array
    {
        $xml = @simplexml_load_string($gml);
        if ($xml === false) {
            throw new UpstreamUnavailable('ČÚZK WFS returned invalid XML');
        }
        self::registerNamespaces($xml);

        $features = [];
        foreach ($xml->xpath('//cp:CadastralParcel') as $parcel) {
            self::registerNamespaces($parcel);
            $id = (int) preg_replace('/\D/', '', (string) $parcel->xpath('cp:inspireId//base:localId')[0]);
            $reference = (string) $parcel->xpath('cp:nationalCadastralReference')[0];

            $polygons = [];
            foreach ($parcel->xpath('cp:geometry//gml:Polygon') as $polygon) {
                self::registerNamespaces($polygon);
                $polygons[] = array_map(
                    fn($posList) => self::posListToLonLat((string) $posList),
                    $polygon->xpath('gml:exterior//gml:posList | gml:interior//gml:posList'),
                );
            }

            $features[] = [
                'type' => 'Feature',
                'id' => $id,
                'geometry' => count($polygons) === 1
                    ? ['type' => 'Polygon', 'coordinates' => $polygons[0]]
                    : ['type' => 'MultiPolygon', 'coordinates' => $polygons],
                'properties' => [
                    'parcel_number' => (string) $parcel->xpath('cp:label')[0],
                    'ku_code' => explode('-', $reference, 2)[0],
                    'area_m2' => (int) $parcel->xpath('cp:areaValue')[0],
                    'nahlizeni_url' => "https://nahlizenidokn.cuzk.gov.cz/ZobrazObjekt.aspx?typ=parcela&id=$id",
                ],
            ];
        }
        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    /** "lat lon lat lon ..." → [[lon, lat], ...] */
    public static function posListToLonLat(string $posList): array
    {
        $numbers = array_map('floatval', preg_split('/\s+/', trim($posList)));
        return array_map(fn($pair) => [$pair[1], $pair[0]], array_chunk($numbers, 2));
    }

    private static function registerNamespaces(\SimpleXMLElement $element): void
    {
        foreach (self::NS as $prefix => $uri) {
            $element->registerXPathNamespace($prefix, $uri);
        }
    }
}
