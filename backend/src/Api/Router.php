<?php
declare(strict_types=1);

namespace App\Api;

use App\Http\RateLimiter;
use App\Http\UpstreamUnavailable;

/**
 * Finds the route for "METHOD /path" and turns its result or exception into a JSON response:
 * InvalidArgumentException → 400, OutOfBoundsException → 404, UpstreamUnavailable (ČÚZK) → 502, anything else → 500.
 * A client over the RateLimiter's limit gets 429 before its route runs.
 */
final readonly class Router
{
    private RateLimiter $limiter;

    /** @param array<string, Route> $routes keyed "METHOD /path" */
    public function __construct(private array $routes, ?RateLimiter $limiter = null)
    {
        $this->limiter = $limiter ?? RateLimiter::disabled();
    }

    /**
     * @param array<string, mixed> $query query string parameters
     * @param string $client who is asking (the IP address), for the rate limit
     */
    public function handle(string $method, string $path, array $query, string $client = ''): Response
    {
        $route = $this->routes["$method $path"] ?? null;
        if ($route === null) {
            return Response::error(404, 'Not found');
        }
        $retryAfter = $this->limiter->retryAfter($client);
        if ($retryAfter !== null) {
            return Response::tooManyRequests($retryAfter);
        }
        try {
            return Response::ok(($route->handler)($query), $route->maxAgeSeconds);
        } catch (\InvalidArgumentException $e) {
            return Response::error(400, $e->getMessage());
        } catch (\OutOfBoundsException $e) {
            return Response::error(404, $e->getMessage());
        } catch (UpstreamUnavailable $e) {
            return Response::error(502, $e->getMessage());
        } catch (\Throwable $e) {
            error_log((string) $e); // a bug, not bad input: keep the details out of the answer
            return Response::error(500, 'Interní chyba serveru');
        }
    }
}
