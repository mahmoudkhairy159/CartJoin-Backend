<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\User\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Eligibility plus the refund that would result.
 *
 * `refund` is Refund's own preview payload, passed through untransformed so
 * this module never restates money it did not compute. It is null when the
 * request is ineligible — showing a figure next to a rejection invites the
 * customer to argue with a number they were never going to receive.
 */
class ReturnPreviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'eligibility' => (new ReturnEligibilityResource($this->resource['eligibility']))->toArray($request),
            'available_refund_methods' => $this->resource['available_refund_methods'],
            'refund' => $this->resource['refund'],
        ];
    }
}
