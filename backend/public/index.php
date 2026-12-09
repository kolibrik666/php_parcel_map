<?php
declare(strict_types=1);

require __DIR__ . '/../src/parcels.php';
require __DIR__ . '/../src/address.php';

// Front controller: every /api request lands here (php -S router or web server rewrite).
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Open RÚIAN data from ČÚZK (ArcGIS REST). Layers: 1 address point, 5 parcel, 7 cadastral area, 12 municipality.
const RUIAN = 'https://ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer';
const PARCEL_FIELDS = 'id,cisloparcely,druhcislovanikod,vymeraparcely,druhpozemkukod,zpusobyvyuzitipozemku,katastralniuzemi';

function fetchJson(string $url): array
{
    $ctx = stream_context_create(['http' => ['timeout' => 15, 'header' => "User-Agent: parcel-map\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $data = $body === false ? null : json_decode($body, true);
    if (!is_array($data) || isset($data['error'])) {
        throw new RuntimeException('Služba ČÚZK neodpovídá');
    }
    return $data;
}

function ruian(int $layer, array $params): array
{
    return fetchJson(RUIAN . "/$layer/query?" . http_build_query($params + ['f' => 'json']))['features'] ?? [];
}

// Code → name tables (druh pozemku, způsob využití) from the parcel layer's metadata, cached on disk.
function domains(): array
{
    $file = sys_get_temp_dir() . '/parcel_map_domains.json';
    if (is_file($file)) {
        return json_decode((string) file_get_contents($file), true);
    }
    $out = [];
    foreach (fetchJson(RUIAN . '/5?f=json')['fields'] as $field) {
        foreach ($field['domain']['codedValues'] ?? [] as $cv) {
            $out[$field['name']][$cv['code']] = $cv['name'];
        }
    }
    file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
    return $out;
}

/** @param int[] $codes  @return array<int, array{kod:int, nazev:string, obec:string}> */
function cadastralAreas(array $codes): array
{
    if (!$codes) {
        return [];
    }
    $kus = ruian(7, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev,obec', 'returnGeometry' => 'false']);
    $obecCodes = array_unique(array_map(fn($f) => (int) $f['attributes']['obec'], $kus));
    $obce = [];
    foreach (ruian(12, ['where' => 'kod IN (' . implode(',', $obecCodes) . ')', 'outFields' => 'kod,nazev', 'returnGeometry' => 'false']) as $f) {
        $obce[$f['attributes']['kod']] = $f['attributes']['nazev'];
    }
    $out = [];
    foreach ($kus as $f) {
        $a = $f['attributes'];
        $out[$a['kod']] = ['kod' => $a['kod'], 'nazev' => $a['nazev'], 'obec' => $obce[$a['obec']] ?? ''];
    }
    return $out;
}

function parcelResponse(array $features): array
{
    if (!$features) {
        http_response_code(404);
        return ['error' => 'Parcela nenalezena'];
    }
    $a = $features[0]['attributes'];
    $d = domains();
    $ku = cadastralAreas([(int) $a['katastralniuzemi']])[$a['katastralniuzemi']] ?? null;
    return [
        'id' => (int) $a['id'],
        'cislo' => ((int) $a['druhcislovanikod'] === 1 ? 'st. ' : '') . $a['cisloparcely'],
        'ku' => $ku,
        'vymera' => $a['vymeraparcely'],
        'druh' => $d['druhpozemkukod'][$a['druhpozemkukod']] ?? null,
        'vyuziti' => $d['zpusobyvyuzitipozemku'][$a['zpusobyvyuzitipozemku']] ?? null,
        // Leaflet wants [lat, lng]; ArcGIS gives [x=lng, y=lat].
        'rings' => array_map(fn($ring) => array_map(fn($p) => [$p[1], $p[0]], $ring), $features[0]['geometry']['rings'] ?? []),
    ];
}

function capitalizeFirst(string $s): string
{
    foreach (['č' => 'Č', 'ď' => 'Ď', 'ň' => 'Ň', 'ř' => 'Ř', 'š' => 'Š', 'ť' => 'Ť', 'ž' => 'Ž', 'á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ý' => 'Ý'] as $lc => $uc) {
        if (str_starts_with($s, $lc)) {
            return $uc . substr($s, strlen($lc));
        }
    }
    return ucfirst($s);
}

/**
 * Addresses for a typed "street number, town". RÚIAN writes "Václavské náměstí 1700/68, Nové Město, 11000 Praha 1",
 * so a plain prefix match misses abbreviations and the orientation number: find the street first, then the number.
 */
function searchAddresses(string $q, string $prefixWhere): array
{
    $p = parseAddressQuery($q);
    $where = null;
    if (preg_match('/\p{L}{2}/u', $p['street'])) {
        $pattern = streetLikePattern($p['street']);
        $streets = array_map(fn($f) => (int) $f['attributes']['kod'], ruian(4, [
            'where' => implode(' OR ', array_map(fn($v) => "nazev LIKE '$v'", array_unique([$pattern, capitalizeFirst($pattern)]))),
            'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
        ]));
        if ($streets) {
            $where = 'ulice IN (' . implode(',', $streets) . ')';
            if ($p['first'] !== null) {
                $where .= $p['second'] !== null
                    ? " AND cislodomovni={$p['first']} AND cisloorientacni={$p['second']}"
                    : " AND (cisloorientacni={$p['first']} OR cislodomovni={$p['first']})";
            }
        }
    }
    // No street of that name (villages without streets: "č.p. 12, 78814 Lhota"): prefix match on the whole address.
    $features = ruian(1, [
        'where' => $where ?? $prefixWhere, 'outFields' => 'adresa,cisloorientacni', 'outSR' => 4326,
        'returnGeometry' => 'true', 'resultRecordCount' => $p['town'] !== '' ? 200 : 20,
    ]);
    if ($p['town'] !== '') {
        $features = array_filter($features, fn($f) => preg_match('/' . preg_quote($p['town'], '/') . '/iu', $f['attributes']['adresa']));
    }
    // "68" on the house front is the orientation number: list those matches before descriptive-number ones.
    if ($p['first'] !== null) {
        usort($features, fn($a, $b) => ($a['attributes']['cisloorientacni'] !== $p['first']) <=> ($b['attributes']['cisloorientacni'] !== $p['first']));
    }
    return array_map(fn($f) => [
        'adresa' => $f['attributes']['adresa'],
        'lat' => $f['geometry']['y'],
        'lng' => $f['geometry']['x'],
    ], array_slice($features, 0, 6));
}

$routes = [
    'GET /api/health' => fn(): array => ['status' => 'ok'],

    // Autocomplete: cadastral areas by name prefix, addresses by text prefix (RÚIAN LIKE is case-sensitive).
    'GET /api/search' => function (): array {
        $q = trim((string) ($_GET['q'] ?? ''));
        if (strlen($q) < 2 || strlen($q) > 80 || !preg_match('/^[\p{L}\d .,\/-]+$/u', $q)) {
            throw new InvalidArgumentException('Neplatný dotaz');
        }
        $variants = array_unique([$q, capitalizeFirst($q)]);
        $like = fn(string $field) => implode(' OR ', array_map(fn($v) => "$field LIKE '$v%'", $variants));

        $kuCodes = array_map(fn($f) => (int) $f['attributes']['kod'], ruian(7, [
            'where' => $like('nazev'), 'outFields' => 'kod', 'orderByFields' => 'nazev',
            'returnGeometry' => 'false', 'resultRecordCount' => 6,
        ]));
        $adresy = strlen($q) < 3 ? [] : searchAddresses($q, $like('adresa'));
        return ['ku' => array_values(cadastralAreas($kuCodes)), 'adresy' => $adresy];
    },

    // Parcel by cadastral area code and number: "1234", "1234/5" or "st. 123" (building parcel).
    'GET /api/parcel' => function (): array {
        $ku = filter_var($_GET['ku'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($ku === false || !preg_match('~^(st\.?\s*)?(\d{1,5})(?:/(\d{1,4}))?$~i', trim((string) ($_GET['cislo'] ?? '')), $m)) {
            throw new InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
        }
        $where = sprintf(
            'katastralniuzemi=%d AND kmenovecislo=%d AND druhcislovanikod=%d AND poddelenicisla %s',
            $ku, (int) $m[2], $m[1] !== '' ? 1 : 2, isset($m[3]) ? '=' . (int) $m[3] : 'IS NULL'
        );
        return parcelResponse(ruian(5, ['where' => $where, 'outFields' => PARCEL_FIELDS, 'outSR' => 4326, 'returnGeometry' => 'true']));
    },

    // Parcel under a map click.
    'GET /api/parcel-at' => function (): array {
        $lat = filter_var($_GET['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($_GET['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || $lat < 48 || $lat > 51.5 || $lng < 12 || $lng > 19) {
            throw new InvalidArgumentException('Bod leží mimo Českou republiku');
        }
        return parcelResponse(ruian(5, [
            'geometry' => "$lng,$lat", 'geometryType' => 'esriGeometryPoint', 'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects', 'outFields' => PARCEL_FIELDS, 'outSR' => 4326, 'returnGeometry' => 'true',
        ]));
    },

    // ?bbox=minLon,minLat,maxLon,maxLat (WGS84), only small zoomed-in viewports
    'GET /api/parcels' => fn(): array => gmlToGeoJson(fetchParcelsGml(parseBbox($_GET['bbox'] ?? null))),
];

$handler = $routes["$method $path"] ?? null;
if ($handler === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

try {
    echo json_encode($handler(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
