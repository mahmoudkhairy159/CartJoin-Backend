<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorAdminInvite;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never exposes token_hash — the plaintext token only ever exists in the
 * one-shot invite email (GAP-001).
 */
class VendorAdminInviteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role_id' => $this->resource->relationLoaded('role') ? $this->role?->id : $this->role_id,
            'status' => match (true) {
                $this->accepted_at !== null => 'accepted',
                $this->revoked_at !== null => 'revoked',
                $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
                default => 'pending',
            },
            'expires_at' => $this->expires_at,
            'accepted_at' => $this->accepted_at,
            'revoked_at' => $this->revoked_at,
            'created_at' => $this->created_at,
        ];
    }
}
