<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Text values on disk, one file per key, valid for $ttlSeconds. Kept in a folder of the app (backend/var/cache, outside
 * the web root) rather than the system temp folder, which other customers of a shared host can read and write.
 * When the folder cannot be written the cache does nothing, so the app runs uncached instead of failing.
 */
final readonly class FileCache
{
    private function __construct(
        private ?string $dir,
        private int $ttlSeconds,
    ) {
    }

    public static function inDirectory(string $dir, int $ttlSeconds): self
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return self::disabled();
        }
        if (!is_writable($dir)) {
            return self::disabled();
        }
        $cache = new self($dir, $ttlSeconds);
        if (random_int(1, 200) === 1) { // now and then, so the cache cannot grow forever
            $cache->prune();
        }
        return $cache;
    }

    public static function disabled(): self
    {
        return new self(null, 0);
    }

    public function get(string $key): ?string
    {
        $file = $this->file($key);
        if ($file === null || !is_file($file) || filemtime($file) <= time() - $this->ttlSeconds) {
            return null;
        }
        $value = @file_get_contents($file);
        return $value === false ? null : $value;
    }

    public function set(string $key, string $value): void
    {
        $file = $this->file($key);
        if ($file !== null) {
            @file_put_contents($file, $value, LOCK_EX); // a failed write only costs the cache
        }
    }

    /** Deletes expired entries. */
    public function prune(): void
    {
        if ($this->dir === null) {
            return;
        }
        foreach (glob("$this->dir/*.cache") ?: [] as $file) {
            if (@filemtime($file) <= time() - $this->ttlSeconds) {
                @unlink($file);
            }
        }
    }

    private function file(string $key): ?string
    {
        if ($this->dir === null) {
            return null;
        }
        if (!preg_match('/^[a-z0-9_-]{1,64}$/i', $key)) {
            throw new \InvalidArgumentException("Cache key must be a short file-safe token, got \"$key\"");
        }
        return "$this->dir/$key.cache";
    }
}
