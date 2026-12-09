<?php
declare(strict_types=1);

// Open RÚIAN data from ČÚZK (ArcGIS REST). Layers: 1 address point, 4 street, 5 parcel, 7 cadastral area, 12 municipality,
// 30–67 nature protection (PROTECTION_LAYERS).
// Throws RuntimeException when ČÚZK fails, OutOfBoundsException when a parcel does not exist.

const RUIAN = 'https://ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer';
const PARCEL_FIELDS = 'id,cisloparcely,druhcislovanikod,vymeraparcely,druhpozemkukod,zpusobyvyuzitipozemku,katastralniuzemi,zdroj,platiod';
const BUILDING_FIELDS = 'kod,cisladomovni,typstavebnihoobjektukod,zpusobvyuzitikod,castobce,momc,dokonceni,druhkonstrukcekod,'
    . 'obestavenyprostor,pocetbytu,pocetpodlazi,podlahovaplocha,pripojenikanalizacekod,pripojeniplynkod,pripojenivodovodkod,'
    . 'vybavenivytahemkod,zastavenaplocha,zpusobvytapenikod';

function fetchJson(string $url, ?string $post = null): array
{
    $http = ['timeout' => 15, 'header' => "User-Agent: parcel-map\r\n"];
    if ($post !== null) { // a parcel outline can be longer than a URL may be
        $http = ['method' => 'POST', 'content' => $post, 'header' => $http['header'] . "Content-Type: application/x-www-form-urlencoded\r\n"] + $http;
    }
    $ctx = stream_context_create(['http' => $http]);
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

// Code → name tables of a layer (druh pozemku, typ stavby, …) from its metadata, cached on disk.
function domains(int $layer): array
{
    $file = sys_get_temp_dir() . "/parcel_map_domains_$layer.json";
    if (is_file($file)) {
        return json_decode((string) file_get_contents($file), true);
    }
    $out = [];
    foreach (fetchJson(RUIAN . "/$layer?f=json")['fields'] as $field) {
        foreach ($field['domain']['codedValues'] ?? [] as $cv) {
            $out[$field['name']][$cv['code']] = $cv['name'];
        }
    }
    file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
    return $out;
}

/** Names of features by code (municipalities, streets, …). @param int[] $codes  @return array<int, string> */
function names(int $layer, array $codes): array
{
    $codes = array_values(array_unique(array_filter($codes)));
    if (!$codes) {
        return [];
    }
    $out = [];
    foreach (ruian($layer, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev', 'returnGeometry' => 'false']) as $f) {
        $out[$f['attributes']['kod']] = $f['attributes']['nazev'];
    }
    return $out;
}

/** Epoch milliseconds from ArcGIS → "4. 6. 2007", read in Prague time (some dates are stored as local midnight). */
function czechDate(int|float|null $ms): ?string
{
    return $ms === null ? null : (new DateTime('@' . intdiv((int) $ms, 1000)))->setTimezone(new DateTimeZone('Europe/Prague'))->format('j. n. Y');
}

/** @param int[] $codes  @return array<int, array{kod:int, nazev:string, obec:string, obecKod:int}> keyed by code */
function cadastralAreas(array $codes): array
{
    if (!$codes) {
        return [];
    }
    $kus = ruian(7, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev,obec', 'returnGeometry' => 'false']);
    $obce = names(12, array_map(fn($f) => (int) $f['attributes']['obec'], $kus));
    $out = [];
    foreach ($kus as $f) {
        $a = $f['attributes'];
        $out[$a['kod']] = ['kod' => $a['kod'], 'nazev' => $a['nazev'], 'obec' => $obce[$a['obec']] ?? '', 'obecKod' => $a['obec']];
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

/** WHERE clause for a parcel number: "1234", "1234/5" or "st. 123" (building parcel). */
function parcelNumberWhere(string $cislo): string
{
    if (!preg_match('~^(st\.?\s*)?(\d{1,5})(?:/(\d{1,4}))?$~i', trim($cislo), $m)) {
        throw new InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
    }
    return sprintf(
        'kmenovecislo=%d AND druhcislovanikod=%d AND poddelenicisla %s',
        (int) $m[2], $m[1] !== '' ? 1 : 2, isset($m[3]) ? '=' . (int) $m[3] : 'IS NULL'
    );
}

/** Parcel by cadastral area code and number. */
function parcelByNumber(int $ku, string $cislo): array
{
    return parcel(['where' => "katastralniuzemi=$ku AND " . parcelNumberWhere($cislo)]);
}

/**
 * Parcels with number $cislo in cadastral areas or municipalities whose name starts with $place
 * ("Jilem u Sedletína 53/3", "Praha 1361/4"), up to six. @return array<array{ku: array, cislo: string}>
 */
function findParcels(string $place, string $cislo): array
{
    $kuCodes = array_column(array_column(ruian(7, [
        'where' => likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 50,
    ]), 'attributes'), 'kod');
    $obce = array_keys(names(12, array_column(array_column(ruian(12, [
        'where' => likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 10,
    ]), 'attributes'), 'kod')));
    if ($obce) {
        $kuCodes = array_merge($kuCodes, array_column(array_column(ruian(7, [
            'where' => 'obec IN (' . implode(',', $obce) . ')', 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
        ]), 'attributes'), 'kod'));
    }
    $kuCodes = array_unique(array_map('intval', $kuCodes));
    if (!$kuCodes) {
        return [];
    }
    $found = array_column(ruian(5, [
        'where' => 'katastralniuzemi IN (' . implode(',', $kuCodes) . ') AND ' . parcelNumberWhere($cislo),
        'outFields' => 'katastralniuzemi,cisloparcely,druhcislovanikod', 'returnGeometry' => 'false', 'resultRecordCount' => 6,
    ]), 'attributes');
    $kus = cadastralAreas(array_column($found, 'katastralniuzemi'));
    return array_map(fn($a) => [
        'ku' => $kus[$a['katastralniuzemi']] ?? null,
        'cislo' => ((int) $a['druhcislovanikod'] === 1 ? 'st. ' : '') . $a['cisloparcely'],
    ], $found);
}

/** Parcel under a WGS84 point. */
function parcelAt(float $lat, float $lng): array
{
    return parcel(['geometry' => "$lng,$lat", 'geometryType' => 'esriGeometryPoint', 'inSR' => 4326, 'spatialRel' => 'esriSpatialRelIntersects']);
}

/** One parcel matching the query $params, with names for its codes, its buildings and its outline as [lat, lng] rings. */
function parcel(array $params): array
{
    $features = ruian(5, $params + ['outFields' => PARCEL_FIELDS, 'outSR' => 4326, 'returnGeometry' => 'true']);
    if (!$features) {
        throw new OutOfBoundsException('Parcela nenalezena');
    }
    $a = $features[0]['attributes'];
    $d = domains(5);
    return [
        'id' => (int) $a['id'],
        'cislo' => ((int) $a['druhcislovanikod'] === 1 ? 'st. ' : '') . $a['cisloparcely'],
        'ku' => cadastralAreas([(int) $a['katastralniuzemi']])[$a['katastralniuzemi']] ?? null,
        'vymera' => $a['vymeraparcely'],
        'druhCislovani' => $d['druhcislovanikod'][$a['druhcislovanikod']] ?? null,
        'druh' => $d['druhpozemkukod'][$a['druhpozemkukod']] ?? null,
        'vyuziti' => $d['zpusobyvyuzitipozemku'][$a['zpusobyvyuzitipozemku']] ?? null,
        'mapa' => $d['zdroj'][$a['zdroj']] ?? null,
        'platiOd' => czechDate($a['platiod']),
        'stavby' => buildings((int) $a['id']),
        'ochrana' => protectedAreas($features[0]['geometry']['rings'] ?? []),
        // Leaflet wants [lat, lng]; ArcGIS gives [x=lng, y=lat].
        'rings' => array_map(fn($ring) => array_map(fn($p) => [$p[1], $p[0]], $ring), $features[0]['geometry']['rings'] ?? []),
    ];
}

/** Buildings whose identification parcel is $parcelId, with their addresses and technical data (null when unknown). */
function buildings(int $parcelId): array
{
    $found = array_column(ruian(3, ['where' => "identifikacniparcela=$parcelId", 'outFields' => BUILDING_FIELDS, 'returnGeometry' => 'false']), 'attributes');
    if (!$found) {
        return [];
    }
    $addresses = array_column(ruian(1, [
        'where' => 'stavebniobjekt IN (' . implode(',', array_column($found, 'kod')) . ')',
        'outFields' => 'adresa,ulice,stavebniobjekt', 'returnGeometry' => 'false',
    ]), 'attributes');
    $streets = names(4, array_column($addresses, 'ulice'));
    $parts = names(11, array_column($found, 'castobce'));
    $districts = names(8, array_column($found, 'momc'));
    $d = domains(3);
    $code = fn(string $field, $value) => $value === null ? null : ($d[$field][$value] ?? null);

    return array_map(function (array $b) use ($addresses, $streets, $parts, $districts, $code) {
        $own = array_filter($addresses, fn($a) => $a['stavebniobjekt'] === $b['kod']);
        $prefix = [1 => 'č. p. ', 2 => 'č. ev. '][$b['typstavebnihoobjektukod']] ?? null;
        return [
            'kod' => $b['kod'],
            'typ' => $code('typstavebnihoobjektukod', $b['typstavebnihoobjektukod']),
            'cislo' => $prefix !== null && $b['cisladomovni'] ? $prefix . $b['cisladomovni'] : null,
            'castObce' => $b['castobce'] ? ['kod' => $b['castobce'], 'nazev' => $parts[$b['castobce']] ?? ''] : null,
            'mestskaCast' => $districts[$b['momc']] ?? null,
            'vyuziti' => $code('zpusobvyuzitikod', $b['zpusobvyuzitikod']),
            'ulice' => array_values(array_unique(array_filter(array_map(fn($a) => $streets[$a['ulice']] ?? null, $own)))),
            // "Mahlerovy sady 2699/1, Žižkov, 13000 Praha 3" → "Mahlerovy sady 2699/1"
            'adresy' => array_values(array_map(fn($a) => explode(',', $a['adresa'], 2)[0], $own)),
            'dokonceni' => czechDate($b['dokonceni']),
            'konstrukce' => $code('druhkonstrukcekod', $b['druhkonstrukcekod']),
            'podlazi' => $b['pocetpodlazi'],
            'byty' => $b['pocetbytu'],
            'zastavenaPlocha' => $b['zastavenaplocha'],
            'podlahovaPlocha' => $b['podlahovaplocha'],
            'obestavenyProstor' => $b['obestavenyprostor'],
            'vodovod' => $code('pripojenivodovodkod', $b['pripojenivodovodkod']),
            'kanalizace' => $code('pripojenikanalizacekod', $b['pripojenikanalizacekod']),
            'plyn' => $code('pripojeniplynkod', $b['pripojeniplynkod']),
            'vytapeni' => $code('zpusobvytapenikod', $b['zpusobvytapenikod']),
            'vytah' => $code('vybavenivytahemkod', $b['vybavenivytahemkod']),
        ];
    }, $found);
}

// RÚIAN nature protection layers (AOPK data), keyed for the frontend's labels, in display order.
const PROTECTION_LAYERS = [
    30 => 'narodniPark', 34 => 'zonaNarodnihoParku', 38 => 'klidoveUzemi', 32 => 'ochrannePasmoNarodnihoParku',
    40 => 'chko', 42 => 'zonaChko',
    44 => 'narodniPrirodniRezervace', 46 => 'ochrannePasmoNarodniPrirodniRezervace',
    48 => 'narodniPrirodniPamatka', 50 => 'ochrannePasmoNarodniPrirodniPamatky',
    52 => 'prirodniRezervace', 54 => 'ochrannePasmoPrirodniRezervace',
    56 => 'prirodniPamatka', 58 => 'ochrannePasmoPrirodniPamatky',
    60 => 'evropskyVyznamnaLokalita', 62 => 'ptaciOblast',
    63 => 'pamatnyStrom', 65 => 'ochrannePasmoPamatnehoStromu', 67 => 'smluvneChraneneUzemi',
];
// Zone subtype codes carry no names in the service; the order follows § 17 and § 18 of Act 114/1992 Sb.
const PROTECTION_ZONES = [
    8 => 'přírodní', 9 => 'přírodě blízká', 10 => 'soustředěné péče', 11 => 'kulturní krajiny',
    12 => 'I. zóna', 13 => 'II. zóna', 14 => 'III. zóna', 15 => 'IV. zóna',
];

/**
 * Protected areas, zones and memorial trees the parcel outline touches, as layer key => names.
 * @param array $rings ArcGIS rings in EPSG:4326 ([lng, lat] points)
 */
function protectedAreas(array $rings): array
{
    $points = array_merge([], ...$rings);
    if (!$points) {
        return [];
    }
    $lng = array_column($points, 0);
    $lat = array_column($points, 1);
    $results = fetchJson(RUIAN . '/identify', http_build_query([
        'geometry' => json_encode(['rings' => $rings]), 'geometryType' => 'esriGeometryPolygon', 'sr' => 4326,
        'layers' => 'all:' . implode(',', array_keys(PROTECTION_LAYERS)), 'tolerance' => 0,
        'mapExtent' => implode(',', [min($lng), min($lat), max($lng), max($lat)]), 'imageDisplay' => '400,400,96',
        'returnGeometry' => 'false', 'f' => 'json',
    ]))['results'] ?? [];
    $found = [];
    foreach ($results as $r) {
        $a = $r['attributes']; // identify returns attributes under their aliases
        $name = in_array($r['layerId'], [34, 42], true)
            ? PROTECTION_ZONES[(int) $a['Subtyp účelového prvku']] ?? null
            : $a['Název účelového prvku'] ?? null;
        if (isset(PROTECTION_LAYERS[$r['layerId']]) && $name !== null && $name !== 'Null') {
            $found[$r['layerId']][$name] = true;
        }
    }
    $out = [];
    foreach (PROTECTION_LAYERS as $layer => $key) {
        if (isset($found[$layer])) {
            $out[$key] = array_keys($found[$layer]);
        }
    }
    return $out;
}
