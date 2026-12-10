<?php
declare(strict_types=1);

namespace App\Http;

/**
 * At most $limit requests per client in each $windowSeconds (a fixed window), counted in one small file per client in
 * backend/var/ratelimit. It keeps one visitor from flooding ČÚZK through this API. Like FileCache, it lets everything
 * through when the folder cannot be written, so a missing permission never takes the app down.
 */
final readonly class RateLimiter
{
    private function __construct(
        private ?string $dir,
        private int $limit,
        private int $windowSeconds,
    ) {
    }

    public static function inDirectory(string $dir, int $limit, int $windowSeconds): self
    {
        if ((!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) || !is_writable($dir)) {
            return self::disabled();
        }
        $limiter = new self($dir, $limit, $windowSeconds);
        if (random_int(1, 200) === 1) {
            $limiter->prune();
        }
        return $limiter;
    }

    public static function disabled(): self
    {
        return new self(null, 0, 1);
    }

    /** Counts one request of $client; returns null when it may go on, else the seconds until the window resets. */
    public function retryAfter(string $client, ?int $now = null): ?int
    {
        if ($this->dir === null) {
            return null;
        }
        $now ??= time();
        $handle = @fopen("$this->dir/" . sha1($client) . '.hits', 'c+'); // the client (an IP) never reaches the path
        if ($handle === false || !flock($handle, LOCK_EX)) {
            return null;
        }
        try {
            [$start, $count] = array_map('intval', explode(' ', stream_get_contents($handle) ?: '0 0') + [1 => 0]);
            if ($now >= $start + $this->windowSeconds) {
                [$start, $count] = [$now, 0];
            }
            if ($count >= $this->limit) {
                return max(1, $start + $this->windowSeconds - $now);
            }
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, "$start " . ($count + 1));
            return null;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** Deletes the counters of clients that have not been seen for a whole window. */
    public function prune(): void
    {
        if ($this->dir === null) {
            return;
        }
        foreach (glob("$this->dir/*.hits") ?: [] as $file) {
            if (@filemtime($file) <= time() - $this->windowSeconds) {
                @unlink($file);
            }
        }
    }
}
