<?php
declare(strict_types=1);

namespace App\Api;

final readonly class Response
{
    public function __construct(
        public int $status,
        public array $body,
        public string $cacheControl = 'no-store',
    ) {
    }

    /** A successful answer the browser (or a CDN) may reuse for $maxAgeSeconds; 0 means never. */
    public static function ok(array $body, int $maxAgeSeconds): self
    {
        return new self(200, $body, $maxAgeSeconds > 0 ? "public, max-age=$maxAgeSeconds" : 'no-store');
    }

    public static function error(int $status, string $message): self
    {
        return new self($status, ['error' => $message]);
    }

    public function json(): string
    {
        return json_encode($this->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header("Cache-Control: $this->cacheControl");
        echo $this->json();
    }
}
