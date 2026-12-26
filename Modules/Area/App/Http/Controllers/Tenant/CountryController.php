<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Tenant;

use Modules\Area\App\Contracts\CountryServiceInterface;
use Modules\Area\App\Http\Controllers\Concerns\GeoReadController;
use Modules\Area\App\resources\Tenant\Country\CountryCollection;
use Modules\Area\App\resources\Tenant\Country\CountryResource;

/**
 * Read-only country reference data for the tenant-api surface.
 * All behaviour lives in GeoReadController; this class is configuration only.
 */
class CountryController extends GeoReadController
{
    public const GEO_ID_FILTERS = ['currencyId'];

    public function __construct(
        protected CountryServiceInterface $countryService
    ) {
        parent::__construct();
    }

    protected function guardName(): string
    {
        return 'tenant-api';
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

    protected function notFoundMessage(): string
    {
        return __('area::app.countries.not-found');
    }
}
