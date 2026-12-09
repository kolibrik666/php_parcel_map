<?php
declare(strict_types=1);

// Open RÚIAN data from ČÚZK (ArcGIS REST). Layers: 1 address point, 4 street, 5 parcel, 7 cadastral area, 12 municipality.
// Throws RuntimeException when ČÚZK fails, OutOfBoundsException when a parcel does not exist.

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
 * RÚIAN's LIKE is case-sensitive: also try the pattern with a capital first letter.
 * $pattern must already be validated (letters, digits, spaces, . , / - and the % this code adds).
 */
function likeAnyCase(string $field, string $pattern): string
{
    return implode(' OR ', array_map(fn($p) => "$field LIKE '$p'", array_unique([$pattern, capitalizeFirst($pattern)])));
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

/** @param int[] $codes  @return array<int, array{kod:int, nazev:string, obec:string}> keyed by code */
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

/** Cadastral areas whose name starts with $q, up to six. */
function findCadastralAreas(string $q): array
{
    $codes = array_map(fn($f) => (int) $f['attributes']['kod'], ruian(7, [
        'where' => likeAnyCase('nazev', "$q%"), 'outFields' => 'kod', 'orderByFields' => 'nazev',
        'returnGeometry' => 'false', 'resultRecordCount' => 6,
    ]));
    return array_values(cadastralAreas($codes));
}

/** Parcel by cadastral area code and number: "1234", "1234/5" or "st. 123" (building parcel). */
function parcelByNumber(int $ku, string $cislo): array
{
    if (!preg_match('~^(st\.?\s*)?(\d{1,5})(?:/(\d{1,4}))?$~i', trim($cislo), $m)) {
        throw new InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
    }
    return parcel(['where' => sprintf(
        'katastralniuzemi=%d AND kmenovecislo=%d AND druhcislovanikod=%d AND poddelenicisla %s',
        $ku, (int) $m[2], $m[1] !== '' ? 1 : 2, isset($m[3]) ? '=' . (int) $m[3] : 'IS NULL'
    )]);
}

/** Parcel under a WGS84 point. */
function parcelAt(float $lat, float $lng): array
{
    return parcel(['geometry' => "$lng,$lat", 'geometryType' => 'esriGeometryPoint', 'inSR' => 4326, 'spatialRel' => 'esriSpatialRelIntersects']);
}

/** One parcel matching the query $params, with names for its codes and its outline as [lat, lng] rings. */
function parcel(array $params): array
{
    $features = ruian(5, $params + ['outFields' => PARCEL_FIELDS, 'outSR' => 4326, 'returnGeometry' => 'true']);
    if (!$features) {
        throw new OutOfBoundsException('Parcela nenalezena');
    }
    $a = $features[0]['attributes'];
    $d = domains();
    return [
        'id' => (int) $a['id'],
        'cislo' => ((int) $a['druhcislovanikod'] === 1 ? 'st. ' : '') . $a['cisloparcely'],
        'ku' => cadastralAreas([(int) $a['katastralniuzemi']])[$a['katastralniuzemi']] ?? null,
        'vymera' => $a['vymeraparcely'],
        'druh' => $d['druhpozemkukod'][$a['druhpozemkukod']] ?? null,
        'vyuziti' => $d['zpusobyvyuzitipozemku'][$a['zpusobyvyuzitipozemku']] ?? null,
        // Leaflet wants [lat, lng]; ArcGIS gives [x=lng, y=lat].
        'rings' => array_map(fn($ring) => array_map(fn($p) => [$p[1], $p[0]], $ring), $features[0]['geometry']['rings'] ?? []),
    ];
}
