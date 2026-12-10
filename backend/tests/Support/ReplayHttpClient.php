<?php
declare(strict_types=1);

namespace App\Tests\Support;

use App\Http\CurlHttpClient;
use App\Http\HttpClient;
use App\Http\Request;
use RuntimeException;

/**
 * Answers requests from recorded ČÚZK responses in tests/fixtures/http, so the API tests run offline and always
 * see the same data. Record missing ones against the live services with RECORD_FIXTURES=1 vendor/bin/phpunit.
 * Remembers the size of every batch, so tests can check which calls went out together.
 */
final class ReplayHttpClient implements HttpClient
{
    /** @var list<int> */
    public array $batchSizes = [];

    private function __construct(
        private readonly string $dir,
        private readonly ?HttpClient $recordFrom,
    ) {
    }

    public static function fromFixtures(): self
    {
        $record = getenv('RECORD_FIXTURES') === '1';
        return new self(dirname(__DIR__) . '/fixtures/http', $record ? new CurlHttpClient() : null);
    }

    public function sendAll(array $requests): array
    {
        $this->batchSizes[] = count($requests);
        $bodies = [];
        foreach ($requests as $key => $request) {
            $file = "$this->dir/{$request->cacheKey()}.json";
            if (!is_file($file)) {
                $this->record($request, $file);
            }
            $bodies[$key] = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['response'];
        }
        return $bodies;
    }

    private function record(Request $request, string $file): void
    {
        if ($this->recordFrom === null) {
            throw new RuntimeException("No recorded answer for $request->url (run with RECORD_FIXTURES=1 to record it)");
        }
        $response = $this->recordFrom->sendAll([$request])[0];
        $fixture = ['url' => $request->url, 'post' => $request->body, 'response' => $response];
        file_put_contents($file, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
}
