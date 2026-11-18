<?php

namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;

/**
 * Driver-agnostic, version-bumped read-through cache for hot marketplace paths.
 *
 * Uses per-namespace integer version counters rather than Cache::tags() so
 * invalidation behaves identically across file, database, array, and Redis stores.
 */
class MarketplaceCacheService
{
    public const NS_TAXONOMY = 'taxonomy';

    public const NS_HOME = 'home';

    public const NS_CATALOG = 'catalog';

    public const NS_SITEMAP = 'sitemap';

    public const NS_USER_PREFIX = 'user_badges.';

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function remember(string $namespace, string $key, int $ttlSeconds, callable $callback): mixed
    {
        if (! $this->isEnabled() || $ttlSeconds <= 0) {
            return $callback();
        }

        $versionedKey = $this->buildKey($namespace, $key);

        /** @var T */
        return Cache::remember(
            $versionedKey,
            now()->addSeconds($ttlSeconds),
            static fn (): mixed => $callback(),
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function rememberTaxonomy(string $key, callable $callback): mixed
    {
        return $this->remember(
            self::NS_TAXONOMY,
            $key,
            (int) config('mitlance.cache.taxonomy_ttl', 3600),
            $callback
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function rememberHome(string $key, callable $callback): mixed
    {
        return $this->remember(
            self::NS_HOME,
            $key,
            (int) config('mitlance.cache.home_ttl', 300),
            $callback
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function rememberCatalog(string $key, callable $callback): mixed
    {
        return $this->remember(
            self::NS_CATALOG,
            $key,
            (int) config('mitlance.cache.catalog_ttl', 300),
            $callback
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function rememberSitemap(callable $callback): mixed
    {
        return $this->remember(
            self::NS_SITEMAP,
            'xml',
            (int) config('mitlance.cache.sitemap_ttl', 1800),
            $callback
        );
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function rememberUserBadges(int $userId, callable $callback): mixed
    {
        return $this->remember(
            self::NS_USER_PREFIX.$userId,
            'summary',
            (int) config('mitlance.cache.user_badges_ttl', 60),
            $callback
        );
    }

    public function bump(string ...$namespaces): void
    {
        foreach ($namespaces as $namespace) {
            $versionKey = $this->versionKey($namespace);
            $current = (int) Cache::get($versionKey, 1);
            Cache::forever($versionKey, $current + 1);
        }
    }

    public function bumpUserBadges(int $userId): void
    {
        $this->bump(self::NS_USER_PREFIX.$userId);
    }

    public function bumpMarketplaceCatalog(): void
    {
        $this->bump(self::NS_HOME, self::NS_CATALOG, self::NS_SITEMAP);
    }

    public function bumpAll(): void
    {
        $this->bump(self::NS_TAXONOMY, self::NS_HOME, self::NS_CATALOG, self::NS_SITEMAP);
    }

    public function isEnabled(): bool
    {
        return (bool) config('mitlance.cache.enabled', true);
    }

    public function version(string $namespace): int
    {
        return (int) Cache::rememberForever($this->versionKey($namespace), static fn (): int => 1);
    }

    private function buildKey(string $namespace, string $key): string
    {
        return sprintf('mitlance:cache:%s:v%d:%s', $namespace, $this->version($namespace), $key);
    }

    private function versionKey(string $namespace): string
    {
        return 'mitlance:cache:version:'.$namespace;
    }
}
