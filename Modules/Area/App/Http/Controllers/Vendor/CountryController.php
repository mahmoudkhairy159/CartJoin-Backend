<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Vendor;

use Illuminate\Http\Request;
use Modules\Area\App\Contracts\CountryServiceInterface;
use Modules\Area\App\Http\Controllers\Concerns\GeoReadController;
use Modules\Area\App\resources\Vendor\Country\CountryCollection;
use Modules\Area\App\resources\Vendor\Country\CountryResource;

/**
 * Read-only country reference data for the vendor-api surface.
 * All behaviour lives in GeoReadController; this class is configuration only.
 */
class CountryController extends GeoReadController
{
    public function __construct(
        protected CountryServiceInterface $countryService
    ) {
        parent::__construct();
    }

    protected function guardName(): string
    {
        return 'vendor-api';
    }

    protected function geoService(): CountryServiceInterface
    {
        return $this->countryService;
    }

    protected function resourceClass(): string
    {
        return CountryResource::class;
    }

    protected function collectionClass(): string
    {
        return CountryCollection::class;
    }

    protected function listSelected(): array
    {
        return ['id', 'code', 'phone_code', 'timezone', 'currency_id', 'is_active'];
    }

    protected function listWith(): array
    {
        return ['translations', 'currency.translations'];
    }

    protected function listFilters(Request $request): array
    {
        return array_merge(parent::listFilters($request), $request->only(['currencyId']));
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.countries.not-found');
    }
}
