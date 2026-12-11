<?php
declare(strict_types=1);

namespace GraphMind\Http;

/**
 * Counts requests per visitor in fixed time windows, stored in small files so it works
 * without Redis or a database. Used on the public demo to protect the AI quota.
 */
final class RateLimiter
{
    public function __construct(
        private readonly string $dir,
        private readonly int $limit,
        private readonly int $windowSeconds,
        private readonly \Closure|null $clock = null,
    ) {
    }

    /**
     * Build from a setting like "20/600" (20 requests per 600 seconds).
     * Empty or "0" disables the limit (returns null).
     */
    public static function fromSetting(string $setting, string $dir): ?self
    {
        if (!preg_match('#^\s*(\d+)\s*/\s*(\d+)\s*$#', $setting, $m) || (int) $m[1] === 0) {
            return null;
        }
        return new self($dir, (int) $m[1], max(1, (int) $m[2]));
    }

    /**
     * Record one request for this key.
     *
     * @return int  0 if allowed, otherwise the seconds to wait before trying again.
     */
    public function hit(string $key): int
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
        $file = $this->dir . '/' . hash('sha256', $key) . '.json';
        $now  = $this->clock ? ($this->clock)() : time();

        $fp = fopen($file, 'c+');
        if ($fp === false) {
            return 0; // never block visitors because of a storage problem
        }
        try {
            flock($fp, LOCK_EX);
            $state = json_decode((string) stream_get_contents($fp), true);
            if (!is_array($state) || $now - ($state['start'] ?? 0) >= $this->windowSeconds) {
                $state = ['start' => $now, 'count' => 0];
            }
            if ($state['count'] >= $this->limit) {
                return max(1, $state['start'] + $this->windowSeconds - $now);
            }
            $state['count']++;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($state));
            return 0;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
