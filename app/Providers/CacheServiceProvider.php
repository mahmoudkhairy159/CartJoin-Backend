<?php

declare(strict_types=1);

namespace App\Providers;

use App\Types\CacheKeysType;
use Illuminate\Support\ServiceProvider;
use Modules\Area\App\Repositories\CityRepository;
use Modules\Area\App\Repositories\CountryRepository;
use Modules\Area\App\Repositories\StateRepository;
use Modules\Core\App\Services\ReferenceDataCache;

class CacheServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->registerCacheKeys();
    }

    /**
     * Bind cache keys and their closures to the container.
     *
     * @return void
     */
    private function registerCacheKeys()
    {
        $cacheKeys = $this->getCacheKeys();

        foreach ($cacheKeys as $key => $closure) {
            $this->app->bind($key, $closure);
        }
    }

    /**
     * Get an array of cache keys and their closures.
     *
     * @return array
     */
    private function getCacheKeys()
    {
        $cacheData = [];

        $countriesCacheKeys = CacheKeysType::getCountriesCacheKeys();

        // Register countries cache
        foreach ($countriesCacheKeys as $countriesCacheKey) {
            $cacheData[$countriesCacheKey] = function () use ($countriesCacheKey) {
                $locale = core()->getCurrentLocale();

                return app(ReferenceDataCache::class)->remember('geography', null, $countriesCacheKey.':'.$locale, function () use ($locale) {
                    return app(CountryRepository::class)->getAllActive($locale);
                });
            };
        }

        // Static cache definitions for cities, states, and event categories
        $cacheData = array_merge($cacheData, [
            // Cities Cache
            CacheKeysType::CITIES_CACHE => function () {
                return app(ReferenceDataCache::class)->remember('geography', null, CacheKeysType::CITIES_CACHE, function () {
                    return app(CityRepository::class)->getAll()->get();
                });
            },

            // States Cache
            CacheKeysType::STATES_CACHE => function () {
                return app(ReferenceDataCache::class)->remember('geography', null, CacheKeysType::STATES_CACHE, function () {
                    return app(StateRepository::class)->getAll()->get();
                });
            },

        ]);

        return $cacheData;
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Additional bootstrapping if needed
    }
}
