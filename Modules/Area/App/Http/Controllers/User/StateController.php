<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\User;

use Modules\Area\App\Contracts\ScopedByCountryInterface;
use Modules\Area\App\Contracts\StateServiceInterface;
use Modules\Area\App\Http\Controllers\Concerns\GeoReadController;
use Modules\Area\App\Http\Controllers\Concerns\ReadsByCountry;
use Modules\Area\App\resources\User\State\StateCollection;
use Modules\Area\App\resources\User\State\StateResource;

/**
 * Read-only state reference data for the user-api surface.
 * All behaviour lives in GeoReadController / ReadsByCountry.
 */
class StateController extends GeoReadController
{
    use ReadsByCountry;

    public const GEO_ID_FILTERS = ['countryId'];

    public function __construct(
        protected StateServiceInterface $stateService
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

    protected function geoService(): StateServiceInterface
    {
        return $this->stateService;
    }

    protected function countryScopedService(): ScopedByCountryInterface
    {
        return $this->stateService;
    }

    protected function resourceClass(): string
    {
        return StateResource::class;
    }

    protected function collectionClass(): string
    {
        return StateCollection::class;
    }

    protected function listSelected(): array
    {
        return ['id', 'country_id', 'code', 'is_active'];
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.states.not-found');
    }
}
