<?php

declare(strict_types=1);

namespace Modules\Commission\App\Builders;

use Modules\Commission\App\DTOs\CommissionBase;
use Modules\Commission\App\Enums\TaxTreatment;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\CommissionPolicy;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Builds the commission base from frozen order-item snapshots.
 *
 *   item subtotal (line_total, tax-inclusive, discount-applied)
 *   - allocated item discount (already reflected in line_total)
 *   + commissionable shipping allocation (optional, pro-rata on line net)
 *   + commissionable tax allocation (only under inclusive policy)
 *   = commission base
 *
 * See research.md R5 for why the discount is taken as the frozen line_total
 * rather than re-allocated from order-level coupon_discount.
 */
final class CommissionBaseBuilder
{
    public function __construct(
        private readonly CommissionPolicy $policy,
    ) {}

    /**
     * @param  string  $lineTotal  order_items.line_total (tax-inclusive, discount-applied)
     * @param  string  $taxAmount  order_items.tax_amount (per unit)
     * @param  int  $quantity  order_items.quantity
     * @param  string|null  $shippingShare  pro-rata shipping allocated to this line (already computed by the caller)
     * @param  int|null  $tenantId  required only when the policy's tax_treatment is 'inherit'
     */
    public function build(
        string $lineTotal,
        string $taxAmount,
        int $quantity,
        ?string $shippingShare = null,
        ?int $tenantId = null,
    ): CommissionBase {
        $lineGross = CommissionMath::num($lineTotal);
        $lineTax = CommissionMath::mul($taxAmount, (string) $quantity); // tax_amount is per-unit
        $lineNet = CommissionMath::sub($lineGross, $lineTax); // tax-exclusive subtotal

        $taxTreatment = $this->resolveTaxTreatment($tenantId);

        // Base starts from the tax-inclusive or tax-exclusive subtotal.
        $base = $taxTreatment === TaxTreatment::INCLUSIVE
            ? $lineGross
            : $lineNet;

        $includeShipping = $this->policy->includeShipping();
        $share = '0.00';
        if ($includeShipping && $shippingShare !== null) {
            $share = CommissionMath::num($shippingShare);
            $base = CommissionMath::add($base, $share);
        }

        // Negative/zero base collapses to zero — no negative vendor position.
        if (CommissionMath::cmp($base, '0') < 0) {
            $base = '0.00';
        }

        return new CommissionBase(
            lineGross: $lineGross,
            lineTax: $lineTax,
            lineNet: $lineNet,
            shippingShare: $share,
            base: CommissionMath::normalizeScale($base),
            taxTreatment: $taxTreatment,
            includeShipping: $includeShipping,
        );
    }

    /**
     * Resolve the effective tax treatment, following `inherit` to the
     * tenant's actual tenant_settings.tax_mode row when configured.
     *
     * `tenant_settings` is a DB table, not a config file — there is no
     * `config('tenant_settings.tax_mode')` key to read. Without $tenantId
     * (or without a row for that tenant) this degrades to 'exclusive'
     * rather than throwing, so preview() and any tenant-less caller stay
     * usable.
     */
    private function resolveTaxTreatment(?int $tenantId): TaxTreatment
    {
        $configured = $this->policy->taxTreatment();

        if ($configured !== TaxTreatment::INHERIT) {
            return $configured;
        }

        if ($tenantId === null) {
            return TaxTreatment::EXCLUSIVE;
        }

        $tenantMode = (string) (TenantSetting::where('tenant_id', $tenantId)->value('tax_mode') ?? 'exclusive');

        return match ($tenantMode) {
            'inclusive' => TaxTreatment::INCLUSIVE,
            'exclusive', 'none' => TaxTreatment::EXCLUSIVE,
            default => TaxTreatment::EXCLUSIVE,
        };
    }
}
