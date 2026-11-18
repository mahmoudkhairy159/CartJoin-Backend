<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ServiceCaseEventResource extends JsonResource
{
    public function __construct($resource, private readonly bool $staff = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $changes = $this->changes ?? [];
        if (! $this->staff) {
            unset($changes['owner_id']);
        }

        $data = ['id' => $this->id, 'event_kind' => $this->event_kind->value, 'actor_type' => $this->actor_type->value,
            'from_status' => $this->from_status?->value, 'to_status' => $this->to_status->value,
            'result_revision' => $this->result_revision, 'message' => $this->note, 'changes' => $changes,
            'occurred_at' => $this->occurred_at->toIso8601String()];
        if ($this->staff) {
            $data['actor_name'] = $this->actor_name;
            // A malformed/deleted polymorphic reference must not resolve an actor from another store or vendor.
            $data['actor_id'] = $this->actor_name === null ? null : $this->actor_id;
        }

        return $data;
    }
}
