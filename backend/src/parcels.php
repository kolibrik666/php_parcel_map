<?php
declare(strict_types=1);

// Live cadastral parcels from the ČÚZK INSPIRE WFS, converted to GeoJSON.

const CUZK_CP_WFS = 'https://services.cuzk.cz/wfs/inspire-cp-wfs.asp';
const CRS_4326 = 'urn:ogc:def:crs:EPSG::4326'; // axis order is lat, lon
// Largest allowed viewport (lon span, lat span) in degrees; parcels load only when zoomed in.
const MAX_BBOX_DEG = [0.006, 0.004];

/**
 * Parses "minLon,minLat,maxLon,maxLat" and checks it is a small, valid viewport.
 * @return float[] [minLon, minLat, maxLon, maxLat]
 */
function parseBbox(?string $raw): array
{
    $parts = explode(',', (string)$raw);
    if (count($parts) !== 4 || array_filter($parts, fn($p) => !is_numeric(trim($p)))) {
        throw new InvalidArgumentException('bbox must be minLon,minLat,maxLon,maxLat');
    }
    [$minLon, $minLat, $maxLon, $maxLat] = array_map('floatval', $parts);
    if ($minLon >= $maxLon || $minLat >= $maxLat
        || $minLon < -180 || $maxLon > 180 || $minLat < -90 || $maxLat > 90) {
        throw new InvalidArgumentException('bbox has invalid bounds');
    }
    if ($maxLon - $minLon > MAX_BBOX_DEG[0] || $maxLat - $minLat > MAX_BBOX_DEG[1]) {
        throw new InvalidArgumentException('bbox too large, zoom in');
    }
    return [$minLon, $minLat, $maxLon, $maxLat];
}

function fetchParcelsGml(array $bbox): string
{
    [$minLon, $minLat, $maxLon, $maxLat] = $bbox;
    $url = CUZK_CP_WFS . '?' . http_build_query([
        'service' => 'WFS',
        'version' => '2.0.0',
        'request' => 'GetFeature',
        'typeNames' => 'cp:CadastralParcel',
        'srsName' => CRS_4326,
        'bbox' => "$minLat,$minLon,$maxLat,$maxLon," . CRS_4326,
    ]);
    $context = stream_context_create(['http' => [
        'timeout' => 10,
        'user_agent' => 'php-parcel-map',
        'ignore_errors' => true, // read the body on HTTP errors too, status is checked below
    ]]);
    $body = @file_get_contents($url, false, $context);
    $status = (int)(explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
    if ($body === false || $status !== 200 || !str_contains($body, 'FeatureCollection')) {
        throw new RuntimeException("ČÚZK WFS request failed (HTTP $status)");
    }
    return $body;
}

/** Converts a WFS GetFeature response of cp:CadastralParcel to a GeoJSON FeatureCollection. */
function gmlToGeoJson(string $gml): array
{
    $xml = simplexml_load_string($gml);
    if ($xml === false) {
        throw new RuntimeException('ČÚZK WFS returned invalid XML');
    }
    $xml->registerXPathNamespace('cp', 'http://inspire.ec.europa.eu/schemas/cp/4.0');

    $features = [];
    foreach ($xml->xpath('//cp:CadastralParcel') as $parcel) {
        $parcel->registerXPathNamespace('gml', 'http://www.opengis.net/gml/3.2');
        $parcel->registerXPathNamespace('base', 'http://inspire.ec.europa.eu/schemas/base/3.3');
        $parcel->registerXPathNamespace('cp', 'http://inspire.ec.europa.eu/schemas/cp/4.0');

        $id = (int)preg_replace('/\D/', '', (string)$parcel->xpath('cp:inspireId//base:localId')[0]);
        $ref = (string)$parcel->xpath('cp:nationalCadastralReference')[0];

        $polygons = [];
        foreach ($parcel->xpath('cp:geometry//gml:Polygon') as $polygon) {
            $polygon->registerXPathNamespace('gml', 'http://www.opengis.net/gml/3.2');
            $polygons[] = array_map(
                fn($posList) => posListToLonLat((string)$posList),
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
                'parcel_number' => (string)$parcel->xpath('cp:label')[0],
                'ku_code' => explode('-', $ref, 2)[0],
                'area_m2' => (int)$parcel->xpath('cp:areaValue')[0],
                'nahlizeni_url' => "https://nahlizenidokn.cuzk.gov.cz/ZobrazObjekt.aspx?typ=parcela&id=$id",
            ],
        ];
    }
    return ['type' => 'FeatureCollection', 'features' => $features];
}

/** "lat lon lat lon ..." -> [[lon, lat], ...] */
function posListToLonLat(string $posList): array
{
    $numbers = array_map('floatval', preg_split('/\s+/', trim($posList)));
    return array_map(fn($pair) => [$pair[1], $pair[0]], array_chunk($numbers, 2));
}
