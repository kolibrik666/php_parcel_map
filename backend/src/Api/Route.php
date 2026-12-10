<?php
declare(strict_types=1);

namespace App\Api;

final readonly class Route
{
    /**
     * @param \Closure(array<string, mixed>): array $handler gets the query string parameters, returns the JSON body
     * @param int $maxAgeSeconds how long the browser may reuse a successful answer, 0 for never
     */
    public function __construct(
        public \Closure $handler,
        public int $maxAgeSeconds,
    ) {
    }
}
