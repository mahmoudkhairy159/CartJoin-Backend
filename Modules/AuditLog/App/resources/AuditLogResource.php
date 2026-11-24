<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AuditLog\App\Support\AuditProperties;

final class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'log_name' => $this->log_name,
            'description' => $this->description,
            'event' => $this->event,
            'batch_uuid' => $this->batch_uuid,
            'original_tenant_id' => $this->original_tenant_id,
            'event_id' => $this->event_id,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'causer_type' => $this->causer_type,
            'causer_id' => $this->causer_id,
            'properties' => $this->properties === null ? null : (object) AuditProperties::forRead($this->properties),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
