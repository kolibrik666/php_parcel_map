<?php
declare(strict_types=1);

require __DIR__ . '/../src/parcels.php';

// Front controller: every /api request lands here (php -S router or web server rewrite).
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$routes = [
    'GET /api/health' => fn(): array => ['status' => 'ok'],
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
    echo json_encode(['error' => $e->getMessage()]);
} catch (RuntimeException $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
