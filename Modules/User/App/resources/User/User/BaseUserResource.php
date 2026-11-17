<?php

declare(strict_types=1);

namespace Modules\User\App\resources\User\User;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Resources\Json\JsonResource;

class BaseUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'tenant_id' => $this->tenant_id,
            'active_tenant_id' => app(TenantContextInterface::class)->id(),
            'default_shipping_address_id' => $this->default_shipping_address_id,
            'default_billing_address_id' => $this->default_billing_address_id,
            'must_change_password' => $this->must_change_password,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'login_attempts' => $this->login_attempts,
            'last_failed_login_at' => $this->last_failed_login_at,
            'verified_at' => $this->verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'pending_phone' => $this->pending_phone,
            'image_url' => $this->image_url,
            'preferable_language' => $this->preferable_language,
            'dark_mode' => $this->dark_mode,
            'registered_from' => $this->registered_from,
            'created_at' => $this->created_at?->toISO8601String(),
            'fcm_tokens' => $this->fcmTokens,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'last_login_at' => $this->last_login_at,
            'tenant' => $this->whenLoaded('tenant', function () {
                return $this->tenant ? [
                    'id' => $this->tenant->id,
                    'name' => $this->tenant->name,
                    'email' => $this->tenant->email,
                    'image_url' => $this->tenant->image_url,
                ] : null;
            }),
        ];
    }
}
