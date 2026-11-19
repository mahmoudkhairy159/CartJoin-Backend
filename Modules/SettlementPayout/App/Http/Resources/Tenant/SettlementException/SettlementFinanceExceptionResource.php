<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementException;

use Illuminate\Http\Resources\Json\JsonResource;

final class SettlementFinanceExceptionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'currency_id' => $this->currency_id,
            'reason' => $this->reason->key(),
            'reason_label' => $this->reason->label(),
            'status' => $this->status->key(),
            'status_label' => $this->status->label(),
            'source_id' => $this->source_id,
            'order_id' => $this->order_id,
            'order_item_id' => $this->order_item_id,
            'period_start' => $this->period_start?->toIso8601String(),
            'period_end' => $this->period_end?->toIso8601String(),
            'first_detected_at' => $this->first_detected_at->toIso8601String(),
            'last_detected_at' => $this->last_detected_at->toIso8601String(),
            'latest_review' => $this->whenLoaded('latestReview', fn ($review) => new SettlementFinanceExceptionReviewResource($review)),
            'review_history' => $this->whenLoaded('reviews', fn ($reviews) => SettlementFinanceExceptionReviewResource::collection($reviews)),
        ];
    }
}
