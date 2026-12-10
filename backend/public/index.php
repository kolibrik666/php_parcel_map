<?php
declare(strict_types=1);

require __DIR__ . '/../src/parcels.php';
require __DIR__ . '/../src/ruian.php';
require __DIR__ . '/../src/address.php';

// Front controller: every /api request lands here (php -S router or web server rewrite).
// Routes read and validate input; the work lives in ../src. Errors: InvalidArgumentException → 400,
// OutOfBoundsException → 404, RuntimeException (ČÚZK failed) → 502.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store'); // errors and health; a successful data answer overrides it below

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$routes = [
    'GET /api/health' => fn(): array => ['status' => 'ok'],

    // Autocomplete: parcels by place + number, cadastral areas by name, addresses by street and house number.
    'GET /api/search' => function (): array {
        $q = trim((string) ($_GET['q'] ?? ''));
        if (strlen($q) < 2 || strlen($q) > 80 || !preg_match('/^[\p{L}\d .,\/-]+$/u', $q)) {
            throw new InvalidArgumentException('Neplatný dotaz');
        }
        // "Jilem u Sedletína 53/3": a place name followed by a parcel number.
        $parcely = preg_match('~^(.*?\p{L}.*?)\s+((?:st\.?\s*)?\d{1,5}(?:/\d{1,4})?)$~iu', $q, $m) ? findParcels(trim($m[1]), $m[2]) : [];
        return [
            'parcely' => $parcely,
            'ku' => $parcely ? [] : findCadastralAreas($q),
            // With a parcel hit, skip the slow whole-address fallback ("Korunní 10" still finds the street).
            'adresy' => strlen($q) < 3 ? [] : searchAddresses($q, prefixFallback: !$parcely),
        ];
    },

    // ?ku=727164&cislo=1234/5 (also "st. 123")
    'GET /api/parcel' => function (): array {
        $ku = filter_var($_GET['ku'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($ku === false) {
            throw new InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
        }
        return parcelByNumber($ku, (string) ($_GET['cislo'] ?? ''));
    },

    // ?lat=50.07&lng=14.43, the parcel under a map click
    'GET /api/parcel-at' => function (): array {
        $lat = filter_var($_GET['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($_GET['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || $lat < 48 || $lat > 51.5 || $lng < 12 || $lng > 19) {
            throw new InvalidArgumentException('Bod leží mimo Českou republiku');
        }
        return parcelAt($lat, $lng);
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
    $body = json_encode($handler(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($path !== '/api/health') {
        header('Cache-Control: public, max-age=3600'); // cadastral data changes daily at most
    }
    echo $body;
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (OutOfBoundsException $e) { // before RuntimeException, which it extends
    http_response_code(404);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
