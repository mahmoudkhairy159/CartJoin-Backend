<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason;

final class BostaStatementExceptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = (array) $this->resource;
        $result = Arr::only($row, [
            'id', 'tenant_id', 'binding_id', 'batch_id', 'statement_reference',
            'booking_id', 'shipment_id', 'order_id', 'payment_id', 'tracking_number', 'currency',
        ]);
        foreach (['expected_amount', 'transfer_amount', 'variance_amount'] as $key) {
            $result[$key] = isset($row[$key]) ? bcadd((string) $row[$key], '0', 2) : null;
        }
        $result['reason'] = BostaStatementReviewReason::from((int) $row['reason'])->wireName();
        $result['created_at'] = CarbonImmutable::parse($row['created_at'], 'UTC')->toIso8601String();

        return $result;
    }
}
