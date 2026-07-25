<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Area\App\Contracts\ScopedByCountryInterface;

/**
 * Adds GET /{resource}/country/{country_id} to a read-only geography surface.
 * Mixed into the State and City controllers of the Tenant/Vendor/User surfaces.
 *
 * @mixin GeoReadController
 */
trait ReadsByCountry
{
    abstract protected function countryScopedService(): ScopedByCountryInterface;

    public function getByCountryId(Request $request, int $countryId): JsonResponse
    {
        try {
            $data = $this->countryScopedService()->getByCountryId(
                $countryId,
                filters: ['isActive' => 1],
                with: $this->listWith(),
                perPage: $this->perPage($request),
            );

            return $this->collectionResponse($data);
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
