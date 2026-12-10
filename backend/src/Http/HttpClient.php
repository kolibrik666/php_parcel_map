<?php
declare(strict_types=1);

namespace App\Http;

interface HttpClient
{
    /**
     * Sends the requests (in parallel where the client can) and returns their response bodies under the same keys:
     * null for a request that failed, by network error or a status other than 200.
     *
     * @param array<array-key, Request> $requests
     * @return array<array-key, ?string>
     */
    public function sendAll(array $requests): array;
}
