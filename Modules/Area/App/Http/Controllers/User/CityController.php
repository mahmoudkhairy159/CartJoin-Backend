<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\User;

use Illuminate\Http\Request;
use Modules\Area\App\Contracts\CityServiceInterface;
use Modules\Area\App\Contracts\ScopedByCountryInterface;
use Modules\Area\App\Contracts\ScopedByStateInterface;
use Modules\Area\App\Http\Controllers\Concerns\GeoReadController;
use Modules\Area\App\Http\Controllers\Concerns\ReadsByCountry;
use Modules\Area\App\Http\Controllers\Concerns\ReadsByState;
use Modules\Area\App\resources\User\City\CityCollection;
use Modules\Area\App\resources\User\City\CityResource;

/**
 * Read-only city reference data for the user-api surface.
 * All behaviour lives in GeoReadController / ReadsByCountry / ReadsByState.
 */
class CityController extends GeoReadController
{
    use ReadsByCountry, ReadsByState;

    public function __construct(
        protected CityServiceInterface $cityService
    ) {
        parent::__construct();
    }

    protected function guardName(): string
    {
        return 'user-api';
    }

    protected function requiresAuthentication(): bool
    {
        return false;
    }

    protected function geoService(): CityServiceInterface
    {
        return $this->cityService;
    }

    protected function countryScopedService(): ScopedByCountryInterface
    {
        return $this->cityService;
    }

    protected function stateScopedService(): ScopedByStateInterface
    {
        return $this->cityService;
    }

    protected function resourceClass(): string
    {
        return CityResource::class;
    }

    protected function collectionClass(): string
    {
        return CityCollection::class;
    }

    protected function listSelected(): array
    {
        return ['id', 'state_id', 'country_id', 'is_active'];
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.cities.not-found');
    }

    protected function listFilters(Request $request): array
    {
        $filters = parent::listFilters($request);

        if ($request->filled('country_id')) {
            $filters['countryId'] = $request->get('country_id');
        }

        if ($request->filled('state_id')) {
            $filters['stateId'] = $request->get('state_id');
        }

        return $filters;
    }
}
