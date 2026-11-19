<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\App\Support\OrderOperationsJsonDocument;

final class OrderOperationsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_intersect_key(OrderOperationsJsonDocument::normalize($this->resource), array_flip(['report_type', 'available', 'reason', 'period_start', 'period_end',
            'as_of', 'definition_version', 'generated_at', 'expected_as_of', 'stale', 'stale_reason', 'generation', 'data',
            'generation_id', 'status', 'job_id', 'expires_at']));
    }
}
