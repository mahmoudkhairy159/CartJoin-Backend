<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use App\Support\MasksSensitiveReference;
use Illuminate\Contracts\Encryption\DecryptException;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Contracts\VendorTenantSettingServiceInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;

/**
 * Vendor-facing, READ-ONLY view of the commercial terms that apply to a vendor
 * inside one tenant workspace (REQ-032-004).
 *
 * SCOPE CORRECTION vs. specs/032-settings: the spec and
 * documentation/modules/settings.md both describe a `payout_schedule` and an
 * `auto_publish_products` column on `tenant_vendors`. Neither exists — the
 * table carries `commission_percentage`, `status`, `approved_at` and `notes`
 * only (see Modules/Vendor's create migration). The payout dimension is
 * therefore assembled from the vendor's own `vendor_payout_accounts` rows for
 * the workspace, and auto-publish is read from the TENANT-level
 * `tenant_settings.vendor_product_auto_publish` default, which is where that
 * decision actually lives today. `notes` is deliberately excluded — it is
 * internal admin commentary, not a term disclosed to the vendor.
 *
 * This service owns no table: it reads Vendor's and Tenant's, per the spec's
 * "Settings reads it, doesn't own it" rule.
 */
class VendorTenantSettingService implements VendorTenantSettingServiceInterface
{
    public function __construct(
        protected TenantSettingServiceInterface $tenantSettingService,
    ) {}

    public function termsFor(int $vendorId, int $tenantId): ?array
    {
        $relationship = TenantVendor::query()
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->first();

        // Should be unreachable behind ResolveVendorTenantMiddleware (which
        // already 404s a non-approved pair); kept so a direct service caller
        // cannot read terms for a pair that has no relationship at all.
        if ($relationship === null) {
            return null;
        }

        $tenantSetting = $this->tenantSettingService->findByTenantId($tenantId);

        $payoutAccounts = VendorPayoutAccount::query()
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->get();

        return [
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'status' => $relationship->status?->value,
            'status_label' => $relationship->status?->label(),
            'commission_percentage' => $relationship->commission_percentage,
            'approved_at' => $relationship->approved_at,
            'payout_accounts' => $payoutAccounts->map(static function (VendorPayoutAccount $account): array {
                try {
                    $reference = $account->external_account_reference;
                } catch (DecryptException) {
                    $reference = null;
                }
                $masked = MasksSensitiveReference::mask($reference);

                return [
                    'id' => $account->id,
                    'provider' => $account->provider,
                    'external_account_reference' => $masked,
                    'external_account_reference_masked' => $masked,
                    'is_verified' => $account->is_verified,
                ];
            })->all(),
            'tenant_terms' => [
                'currency_id' => $tenantSetting?->currency_id,
                'timezone' => $tenantSetting?->timezone,
                'tax_rate' => $tenantSetting?->tax_rate,
                'vendor_marketplace_enabled' => (bool) ($tenantSetting?->vendor_marketplace_enabled),
                'vendor_product_auto_publish' => (bool) ($tenantSetting?->vendor_product_auto_publish),
                'return_window_days' => $tenantSetting?->return_window_days,
            ],
        ];
    }
}
