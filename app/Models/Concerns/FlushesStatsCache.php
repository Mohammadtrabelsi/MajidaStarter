<?php

namespace App\Models\Concerns;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps a model's dashboard counters cached for a short time and busts them
 * whenever a row is saved, deleted or restored, so the numbers stay correct
 * without re-running the aggregate on every render / search keystroke.
 */
trait FlushesStatsCache
{
    public const STATS_CACHE_TTL = 60;

    public static function bootFlushesStatsCache(): void
    {
        $flush = static fn () => static::flushStatsCache();

        static::saved($flush);
        static::deleted($flush);

        if (method_exists(static::class, 'restored')) {
            static::restored($flush);
        }
    }

    public static function statsCacheKey(): string
    {
        return 'stats.'.static::class;
    }

    public static function flushStatsCache(): void
    {
        Cache::forget(static::statsCacheKey());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function rememberStats(Closure $callback): mixed
    {
        return Cache::remember(static::statsCacheKey(), static::STATS_CACHE_TTL, $callback);
    }
}
