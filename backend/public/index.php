<?php
declare(strict_types=1);

// Front controller: every /api request lands here (php -S router script, or a web server rewrite of /api/*).
// App::router() wires the objects; Api\ApiController holds the routes and their input validation.

if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"Backend is not installed: run composer install in backend/"}';
    exit;
}
require __DIR__ . '/../vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
App\App::router()->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET)->send();
