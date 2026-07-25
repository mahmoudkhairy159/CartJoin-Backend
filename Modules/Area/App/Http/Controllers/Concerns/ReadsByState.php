<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Area\App\Contracts\ScopedByStateInterface;

/**
 * Adds GET /{resource}/state/{state_id} to a read-only geography surface.
 * Mixed into the City controllers of the Tenant/Vendor/User surfaces.
 *
 * @mixin GeoReadController
 */
trait ReadsByState
{
    abstract protected function stateScopedService(): ScopedByStateInterface;

    public function getByStateId(Request $request, int $stateId): JsonResponse
    {
        try {
            $data = $this->stateScopedService()->getByStateId(
                $stateId,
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
