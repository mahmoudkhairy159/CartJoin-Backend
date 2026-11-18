<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Shared;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class ProductReviewStateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['product_id', 'tenant_id', 'vendor_id', 'status', 'revision', 'content_fingerprint',
            'current_content', 'submitted_content', 'latest_event', 'can_submit', 'can_approve', 'can_reject', 'publication_errors',
            'events', 'history_before_id', 'receipt', 'replayed', 'items', 'next_before_id']);
    }
}
