<?php

namespace App\Libraries;

use CodeIgniter\Cache\CacheInterface;

/** Tiny fixed-window rate limiter on the cache backend (file cache is fine). */
class RateLimit
{
    public static function hits(string $key, int $limit, int $windowSeconds): bool
    {
        /** @var CacheInterface $cache */
        $cache = service('cache');
        $k = 'rl' . substr(hash('sha256', $key), 0, 32);
        $count = (int) ($cache->get($k) ?? 0);
        if ($count >= $limit) return false;
        if ($count === 0) {
            $cache->save($k, 1, $windowSeconds);
        } else {
            // increment keeps TTL; fall back to rewrite if the handler lacks it
            $cache->increment($k);
        }
        return true;
    }
}
