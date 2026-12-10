<?php
declare(strict_types=1);

namespace App\Http;

/** Sends all requests at once with curl_multi, so a batch takes as long as its slowest request. */
final readonly class CurlHttpClient implements HttpClient
{
    public function __construct(
        private int $timeoutSeconds = 15,
        private string $userAgent = 'parcel-map',
    ) {
    }

    public function sendAll(array $requests): array
    {
        if (!$requests) {
            return [];
        }
        $multi = curl_multi_init();
        $handles = [];
        foreach ($requests as $key => $request) {
            $handle = curl_init($request->url);
            curl_setopt_array($handle, $this->options($request));
            curl_multi_add_handle($multi, $handle);
            $handles[$key] = $handle;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi);
            }
        } while ($running && $status === CURLM_OK);

        $bodies = [];
        foreach ($handles as $key => $handle) {
            $ok = curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200;
            $bodies[$key] = $ok ? curl_multi_getcontent($handle) : null;
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
        return $bodies;
    }

    /** @return array<int, mixed> */
    private function options(Request $request): array
    {
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_ENCODING => '', // accept gzip
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            // PHP's curl on Windows ships no CA bundle; trust the system certificate store like the browser does.
            $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        return $options;
    }
}
