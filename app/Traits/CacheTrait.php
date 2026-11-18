<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Support\Facades\Cache;

trait CacheTrait
{
    public function getCache(string $key)
    {
        return Cache::get($key);
    }

    /**
     * Cache a value, or the result of producing one.
     *
     * Callers pass either a ready value or a closure that loads it. The
     * closure form used to be stored *as the closure*: it was wrapped in a
     * second closure that returned it verbatim, so the caller got a Closure
     * back instead of its result — every cached CMS read answered 500 with
     * "Return value must be of type ?CmsPage, Closure returned", and a
     * serializing cache store would have failed outright. A callable is now
     * invoked by Cache::remember as the resolver, which is also what makes
     * the lazy form actually lazy on a cache hit.
     */
    public function setCache(string $key, $value, $timeout)
    {
        if ($value instanceof \Closure) {
            return Cache::remember($key, $timeout, $value);
        }

        return Cache::remember($key, $timeout, function () use ($value) {
            return $value;
        });
    }

    public function deleteCache(string $key)
    {
        return Cache::forget($key);
    }

    public function deleteCaches(array $keys)
    {
        foreach ($keys as $key) {
            $this->deleteCache($key);
        }
    }

    public function clearCache()
    {
        return Cache::flush();
    }

    public function getCacheKeys()
    {
        return Cache::keys();
    }
}
