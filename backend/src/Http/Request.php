<?php
declare(strict_types=1);

namespace App\Http;

/** One outgoing HTTP request: a GET, or a form POST when $body is set (a parcel outline can be longer than a URL may be). */
final readonly class Request
{
    public function __construct(
        public string $url,
        public ?string $body = null,
    ) {
    }

    public function cacheKey(): string
    {
        return sha1($this->url . "\n" . $this->body);
    }
}
