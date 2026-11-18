<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ServiceCaseResource extends JsonResource
{
    public function __construct($resource, private readonly bool $staff = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $data = ['id' => $this->id, 'kind' => $this->kind->value, 'status' => $this->status->value, 'revision' => $this->revision,
            'vendor_id' => $this->vendor_id, 'vendor_name' => $this->vendor_name, 'title' => $this->title, 'message' => $this->opening_message,
            'order_id' => $this->order_id, 'document_id' => $this->document_id, 'source_reference' => $this->source_reference,
            'due_at' => $this->due_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
            'can_appeal' => in_array($this->status->value, [3, 4], true) && (int) $this->latest_warning_id > (int) $this->latest_appeal_id];
        if ($this->staff) {
            $data += ['tenant_id' => $this->tenant_id, 'tenant_name' => $this->tenant_name, 'owner_id' => $this->owner_id, 'owner_name' => $this->owner_name, 'owner_active' => (bool) $this->owner_active];
        }
        if ($this->relationLoaded('events')) {
            $data['events'] = $this->events->map(fn ($event) => (new ServiceCaseEventResource($event, $this->staff))->resolve($request))->all();
            $data['history_before_id'] = $this->events->count() === 100 ? $this->events->min('id') : null;
        }

        return $data;
    }
}
