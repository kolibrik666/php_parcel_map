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

// ČÚZK answers are kept on disk this long: RÚIAN changes at most daily, and repeat views then skip ČÚZK.
const CACHE_TTL = 6 * 3600;

function fetchJson(string $url, ?string $post = null): array
{
    return fetchAll([[$url, $post]])[0];
}

/**
 * ČÚZK JSON for several requests at once, keys kept. A request is a URL or [URL, POST body] (a parcel outline
 * can be longer than a URL may be); null gives null without a call. Fresh answers come from the file cache.
 */
function fetchAll(array $requests): array
{
    $out = [];
    $todo = [];
    foreach ($requests as $k => $r) {
        if ($r === null) {
            $out[$k] = null;
            continue;
        }
        [$url, $post] = is_array($r) ? $r : [$r, null];
        $dir = cacheDir();
        $file = $dir === null ? null : $dir . '/' . sha1($url . "\n" . $post) . '.json';
        if ($file !== null && is_file($file) && filemtime($file) > time() - CACHE_TTL) {
            $out[$k] = json_decode((string) file_get_contents($file), true);
            continue;
        }
        $todo[$k] = [$url, $post, $file];
    }
    foreach (download($todo) as $k => $body) {
        $data = $body === null ? null : json_decode($body, true);
        if (!is_array($data) || isset($data['error'])) {
            throw new RuntimeException('Služba ČÚZK neodpovídá');
        }
        if ($todo[$k][2] !== null) {
            @file_put_contents($todo[$k][2], $body, LOCK_EX); // a failed write only costs the cache
        }
        $out[$k] = $data;
    }
    return array_map(fn($k) => $out[$k], array_combine(array_keys($requests), array_keys($requests)));
}

/** Response bodies (null on failure) for [URL, POST body] requests: in parallel with curl, else one by one. */
function download(array $requests): array
{
    if (!$requests) {
        return [];
    }
    if (!extension_loaded('curl')) {
        return array_map(function (array $r) {
            $http = ['timeout' => 15, 'header' => "User-Agent: parcel-map\r\n"];
            if ($r[1] !== null) {
                $http = ['method' => 'POST', 'content' => $r[1], 'header' => $http['header'] . "Content-Type: application/x-www-form-urlencoded\r\n"] + $http;
            }
            $body = @file_get_contents($r[0], false, stream_context_create(['http' => $http]));
            return $body === false ? null : $body;
        }, $requests);
    }
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $k => [$url, $post]) {
        $h = curl_init($url);
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'parcel-map', CURLOPT_ENCODING => '',
        ] + ($post !== null ? [CURLOPT_POSTFIELDS => $post] : [])
          // PHP's curl on Windows has no CA bundle; use the system certificate store like the browser does.
          + (PHP_OS_FAMILY === 'Windows' ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []));
        curl_multi_add_handle($multi, $h);
        $handles[$k] = $h;
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi);
        }
    } while ($running && $status === CURLM_OK);
    $out = [];
    foreach ($handles as $k => $h) {
        $out[$k] = curl_getinfo($h, CURLINFO_RESPONSE_CODE) === 200 ? curl_multi_getcontent($h) : null;
        curl_multi_remove_handle($multi, $h);
    }
    curl_multi_close($multi);
    return $out;
}

/**
 * backend/var/cache: outside the web root and private to the app (not the shared system temp folder, where other
 * users of a shared host could read or plant answers). Null when PHP cannot write there: the app then runs uncached.
 */
function cacheDir(): ?string
{
    static $dir = false;
    if ($dir !== false) {
        return $dir;
    }
    $dir = dirname(__DIR__) . '/var/cache';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return $dir = null;
    }
    if (!is_writable($dir)) {
        return $dir = null;
    }
    if (random_int(1, 200) === 1) { // now and then, drop expired answers so the cache cannot grow forever
        foreach (glob("$dir/*.json") ?: [] as $f) {
            if (@filemtime($f) < time() - CACHE_TTL) {
                @unlink($f);
            }
        }
    }
    return $dir;
}

/**
 * Runs generator tasks side by side. A task yields a list of requests (see fetchAll) and gets back their answers
 * in the same order; what all tasks yield in one round goes to ČÚZK together. Returns each task's result, keys kept.
 */
function runTasks(array $tasks): array
{
    $out = [];
    while ($tasks) {
        $batch = [];
        foreach ($tasks as $k => $t) {
            if (!$t->valid()) {
                $out[$k] = $t->getReturn();
                unset($tasks[$k]);
                continue;
            }
            foreach ($t->current() as $i => $r) {
                $batch["$k/$i"] = $r;
            }
        }
        $answers = fetchAll($batch);
        foreach ($tasks as $k => $t) {
            $t->send(array_map(fn($i) => $answers["$k/$i"], array_keys($t->current())));
        }
    }
    return $out;
}

function run(Generator $task): mixed
{
    return runTasks([$task])[0];
}

function query(int $layer, array $params): string
{
    return RUIAN . "/$layer/query?" . http_build_query($params + ['f' => 'json']);
}

function ruian(int $layer, array $params): array
{
    return fetchJson(query($layer, $params))['features'] ?? [];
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

// Code → name tables of a layer (druh pozemku, typ stavby, …) from its metadata (cached like every ČÚZK answer).
function domains(int $layer): array
{
    $out = [];
    foreach (fetchJson(RUIAN . "/$layer?f=json")['fields'] as $field) {
        foreach ($field['domain']['codedValues'] ?? [] as $cv) {
            $out[$field['name']][$cv['code']] = $cv['name'];
        }
    }
    return $out;
}

/** Request for the names of features by code (municipalities, streets, …), null when there are none. @param int[] $codes */
function namesQuery(int $layer, array $codes): ?string
{
    $codes = array_values(array_unique(array_filter($codes)));
    return $codes ? query($layer, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev', 'returnGeometry' => 'false']) : null;
}

/** @return array<int, string> code => name, from a namesQuery answer */
function namesOf(?array $answer): array
{
    $out = [];
    foreach ($answer['features'] ?? [] as $f) {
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
    return run(cadastralAreasTask($codes));
}

/** Task for runTasks: see cadastralAreas. */
function cadastralAreasTask(array $codes): Generator
{
    if (!$codes) {
        return [];
    }
    [$kus] = yield [query(7, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev,obec', 'returnGeometry' => 'false'])];
    $kus = $kus['features'] ?? [];
    [$obce] = yield [namesQuery(12, array_map(fn($f) => (int) $f['attributes']['obec'], $kus))];
    $obce = namesOf($obce);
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
    return run(findParcelsTask($place, $cislo));
}

function findParcelsTask(string $place, string $cislo): Generator
{
    $where = parcelNumberWhere($cislo);
    [$kus, $obce] = yield [
        query(7, ['where' => likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 50]),
        query(12, ['where' => likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 10]),
    ];
    $kuCodes = array_column(array_column($kus['features'] ?? [], 'attributes'), 'kod');
    $obce = array_column(array_column($obce['features'] ?? [], 'attributes'), 'kod');
    if ($obce) {
        [$inObce] = yield [query(7, [
            'where' => 'obec IN (' . implode(',', $obce) . ')', 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
        ])];
        $kuCodes = array_merge($kuCodes, array_column(array_column($inObce['features'] ?? [], 'attributes'), 'kod'));
    }
    $kuCodes = array_unique(array_map('intval', $kuCodes));
    if (!$kuCodes) {
        return [];
    }
    [$found] = yield [query(5, [
        'where' => 'katastralniuzemi IN (' . implode(',', $kuCodes) . ') AND ' . $where,
        'outFields' => 'katastralniuzemi,cisloparcely,druhcislovanikod', 'returnGeometry' => 'false', 'resultRecordCount' => 6,
    ])];
    $found = array_column($found['features'] ?? [], 'attributes');
    $kus = yield from cadastralAreasTask(array_column($found, 'katastralniuzemi'));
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
    $rings = $features[0]['geometry']['rings'] ?? [];
    $d = domains(5);
    // These need only the parcel, so their ČÚZK calls run side by side.
    $more = runTasks([
        'ku' => cadastralAreasTask([(int) $a['katastralniuzemi']]),
        'stavby' => buildingsTask((int) $a['id']),
        'ochrana' => protectedAreasTask($rings),
    ]);
    return [
        'id' => (int) $a['id'],
        'cislo' => ((int) $a['druhcislovanikod'] === 1 ? 'st. ' : '') . $a['cisloparcely'],
        'ku' => $more['ku'][$a['katastralniuzemi']] ?? null,
        'vymera' => $a['vymeraparcely'],
        'druhCislovani' => $d['druhcislovanikod'][$a['druhcislovanikod']] ?? null,
        'druh' => $d['druhpozemkukod'][$a['druhpozemkukod']] ?? null,
        'vyuziti' => $d['zpusobyvyuzitipozemku'][$a['zpusobyvyuzitipozemku']] ?? null,
        'mapa' => $d['zdroj'][$a['zdroj']] ?? null,
        'platiOd' => czechDate($a['platiod']),
        'stavby' => $more['stavby'],
        'ochrana' => $more['ochrana'],
        // Leaflet wants [lat, lng]; ArcGIS gives [x=lng, y=lat].
        'rings' => array_map(fn($ring) => array_map(fn($p) => [$p[1], $p[0]], $ring), $rings),
    ];
}

/** Buildings whose identification parcel is $parcelId, with their addresses and technical data (null when unknown). */
function buildingsTask(int $parcelId): Generator
{
    [$found] = yield [query(3, ['where' => "identifikacniparcela=$parcelId", 'outFields' => BUILDING_FIELDS, 'returnGeometry' => 'false'])];
    $found = array_column($found['features'] ?? [], 'attributes');
    if (!$found) {
        return [];
    }
    [$addresses, $parts, $districts] = yield [
        query(1, [
            'where' => 'stavebniobjekt IN (' . implode(',', array_column($found, 'kod')) . ')',
            'outFields' => 'adresa,ulice,stavebniobjekt', 'returnGeometry' => 'false',
        ]),
        namesQuery(11, array_column($found, 'castobce')),
        namesQuery(8, array_column($found, 'momc')),
    ];
    $addresses = array_column($addresses['features'] ?? [], 'attributes');
    $parts = namesOf($parts);
    $districts = namesOf($districts);
    [$streets] = yield [namesQuery(4, array_column($addresses, 'ulice'))];
    $streets = namesOf($streets);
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
function protectedAreasTask(array $rings): Generator
{
    $points = array_merge([], ...$rings);
    if (!$points) {
        return [];
    }
    $lng = array_column($points, 0);
    $lat = array_column($points, 1);
    [$answer] = yield [[RUIAN . '/identify', http_build_query([
        'geometry' => json_encode(['rings' => $rings]), 'geometryType' => 'esriGeometryPolygon', 'sr' => 4326,
        'layers' => 'all:' . implode(',', array_keys(PROTECTION_LAYERS)), 'tolerance' => 0,
        'mapExtent' => implode(',', [min($lng), min($lat), max($lng), max($lat)]), 'imageDisplay' => '400,400,96',
        'returnGeometry' => 'false', 'f' => 'json',
    ])]];
    $results = $answer['results'] ?? [];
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
