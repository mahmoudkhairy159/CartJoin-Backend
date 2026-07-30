<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Vendor\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only commercial terms for the vendor's active tenant workspace
 * (REQ-032-004). Shaped from VendorTenantSettingService::termsFor().
 *
 * Internal admin `notes` on the tenant_vendors row are intentionally absent.
 */
class VendorTenantContextResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $terms = (array) $this->resource;

        return [
            'tenant_id' => $terms['tenant_id'] ?? null,
            'vendor_id' => $terms['vendor_id'] ?? null,
            'status' => $terms['status'] ?? null,
            'status_label' => $terms['status_label'] ?? null,
            'commission_percentage' => $terms['commission_percentage'] ?? null,
            'approved_at' => $terms['approved_at'] ?? null,
            'payout_accounts' => $terms['payout_accounts'] ?? [],
            'tenant_terms' => $terms['tenant_terms'] ?? [],
        ];
    }
}
