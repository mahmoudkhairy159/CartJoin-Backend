<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Reconciliation\ReconciliationState;

final class OperationsQueueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = Arr::only((array) $this->resource, ['queue_id', 'tenant_id', 'tenant_name', 'vendor_id', 'vendor_name', 'source_id', 'reference', 'status', 'document_type', 'policy_id', 'policy_version', 'due_at', 'expires_on', 'observed_at', 'amount', 'currency_id', 'currency_code', 'dispatched_at', 'confirmed_at', 'review_id', 'review_action', 'review_revision', 'reviewed_at']);
        if (isset($this->resource->case_id)) {
            $data += Arr::only((array) $this->resource, ['case_id', 'payment_id', 'refund_id', 'invoice_id', 'order_id', 'reason']);
            $data['state'] = ReconciliationState::from((int) $this->resource->status)->wireName();
            $data['kind'] = ReconciliationKind::from((int) $this->resource->kind)->wireName();
        }
        if (isset($data['amount'])) {
            $data['amount'] = bcadd((string) $data['amount'], '0', 2);
        }
        if (isset($this->resource->vendor_is_active)) {
            $data['vendor_is_active'] = (bool) $this->resource->vendor_is_active;
        }

        return $data;
    }
}
