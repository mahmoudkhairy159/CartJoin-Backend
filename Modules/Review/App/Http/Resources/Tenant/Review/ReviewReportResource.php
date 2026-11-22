<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Tenant\Review;

use Illuminate\Http\Resources\Json\JsonResource;

final class ReviewReportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'review_id' => $this->review_id,
            'reason' => $this->reason->value,
            'reason_label' => $this->reason->label(),
            'created_at' => $this->created_at,
        ];
    }
}
