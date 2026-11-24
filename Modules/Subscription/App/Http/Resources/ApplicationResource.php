<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'reference' => $this->reference, 'business_name' => $this->business_name, 'owner_name' => $this->owner_name,
            'phone' => $this->phone, 'email' => $this->email, 'requested_mode' => $this->requested_mode, 'plan_id' => $this->plan_id, 'requested_offer' => $this->requestedOffer(),
            'status' => $this->status->value, 'revision' => (int) $this->revision, 'linked_application_id' => $this->linked_application_id, 'status_label' => $this->status->label(), 'tenant_id' => $this->tenant_id, 'review_notes' => $this->review_notes,
            'reviewer_id' => $this->reviewer_id, 'reviewed_at' => $this->reviewed_at?->toIso8601String(), 'created_at' => $this->created_at->toIso8601String()];
    }
}
