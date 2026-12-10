<?php
declare(strict_types=1);

namespace App\Http;

/** Fallback for PHP without the curl extension: plain PHP streams, one request after another. */
final readonly class StreamHttpClient implements HttpClient
{
    public function __construct(
        private int $timeoutSeconds = 15,
        private string $userAgent = 'parcel-map',
    ) {
    }

    public function sendAll(array $requests): array
    {
        return array_map($this->send(...), $requests);
    }

    private function send(Request $request): ?string
    {
        $http = [
            'timeout' => $this->timeoutSeconds,
            'user_agent' => $this->userAgent,
            'ignore_errors' => true, // read the status of failed requests too, checked below
        ];
        if ($request->body !== null) {
            $http += ['method' => 'POST', 'content' => $request->body, 'header' => "Content-Type: application/x-www-form-urlencoded\r\n"];
        }
        $body = @file_get_contents($request->url, false, stream_context_create(['http' => $http]));
        $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
        return $body === false || $status !== 200 ? null : $body;
    }
}
