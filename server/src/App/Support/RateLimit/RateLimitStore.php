<?php
declare(strict_types=1);

namespace Loxya\Support\RateLimit;

use Loxya\Services\Cache;
use Saloon\RateLimitPlugin\Contracts\RateLimitStore as RateLimitStoreInterface;

/** Stockage des limites d'appel, dans le cache de l'application. */
final class RateLimitStore implements RateLimitStoreInterface
{
    private const string CACHE_KEY_PREFIX = 'rate-limit';

    private readonly Cache $cache;

    public function __construct(Cache $cache)
    {
        $this->cache = $cache;
    }

    #[\Override]
    public function get(string $key): string|null
    {
        $cacheItem = $this->cache->getItem($this->getCacheKey($key));
        return $cacheItem->isHit() ? (string) $cacheItem->get() : null;
    }

    #[\Override]
    public function set(string $key, string $value, int $ttl): bool
    {
        $cacheItem = $this->cache->getItem($this->getCacheKey($key));
        $cacheItem->set($value);
        $cacheItem->expiresAfter($ttl);

        return $this->cache->save($cacheItem);
    }

    private function getCacheKey(string $key): string
    {
        return sprintf('%s.%s', static::CACHE_KEY_PREFIX, str_replace(':', '.', $key));
    }
}
