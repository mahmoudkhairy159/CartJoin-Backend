<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class OperationsQueueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = Arr::only((array) $this->resource, ['queue_id', 'tenant_id', 'tenant_name', 'vendor_id', 'vendor_name', 'source_id', 'reference', 'status', 'document_type', 'policy_id', 'policy_version', 'due_at', 'expires_on', 'observed_at', 'amount', 'currency_id', 'currency_code', 'dispatched_at', 'confirmed_at', 'review_id', 'review_action', 'review_revision', 'reviewed_at']);
        if (array_key_exists('amount', $data)) {
            $data['amount'] = bcadd((string) $data['amount'], '0', 2);
        }

        return $data;
    }
}
