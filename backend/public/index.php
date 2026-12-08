<?php
declare(strict_types=1);

// Front controller: every /api request lands here (php -S router or web server rewrite).
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$routes = [
    'GET /api/health' => fn(): array => ['status' => 'ok'],
];

$handler = $routes["$method $path"] ?? null;
if ($handler === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

echo json_encode($handler());
