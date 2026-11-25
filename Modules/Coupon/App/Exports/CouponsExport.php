<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Repositories\CouponRepository;

/**
 * Coupon performance export — documentation/modules/coupon.md's KPI section
 * ("redemption rate, discount cost per coupon"), which is why the redeemed
 * and released counts are columns rather than just `used_count`.
 */
class CouponsExport extends BaseExportFile
{
    public function query(): Builder
    {
        return app(CouponRepository::class)
            ->getAll($this->filters, ['translations', 'tenant', 'currency'])
            ->withCount([
                'redemptions as confirmed_redemptions_count' => fn ($q) => $q->where('status', 'confirmed'),
                'redemptions as released_redemptions_count' => fn ($q) => $q->where('status', 'released'),
            ])
            ->withSum([
                'redemptions as total_discount_given' => fn ($q) => $q->where('status', 'confirmed'),
            ], 'discount_amount');
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tenant ID',
            'Currency',
            'Code',
            'Type',
            'Value',
            'Min Order Amount',
            'Max Discount Amount',
            'Global Limit',
            'Per-User Limit',
            'Used Count',
            'Confirmed Redemptions',
            'Released Redemptions',
            'Total Discount Given',
            'Stackable',
            'First Order Only',
            'Status',
            'Starts At',
            'Ends At',
            'English Name',
            'Arabic Name',
            'Created At',
            'Updated At',
        ];
    }

    public function map($coupon): array
    {
        return [
            $coupon->id,
            $coupon->tenant_id,
            $coupon->currency?->code ?? 'N/A',
            $coupon->code,
            CouponType::tryFrom((string) $coupon->type)?->label() ?? $coupon->type,
            (string) $coupon->type === 'fixed' ? \Modules\BaseModule\App\Support\ExportMoney::format($coupon->value) : $coupon->value,
            $coupon->min_order_amount === null ? 'N/A' : \Modules\BaseModule\App\Support\ExportMoney::format($coupon->min_order_amount),
            $coupon->max_discount_amount === null ? 'N/A' : \Modules\BaseModule\App\Support\ExportMoney::format($coupon->max_discount_amount),
            $coupon->usage_limit_global ?? 'Unlimited',
            $coupon->usage_limit_per_user ?? 'Unlimited',
            $coupon->used_count,
            $coupon->confirmed_redemptions_count ?? 0,
            $coupon->released_redemptions_count ?? 0,
            \Modules\BaseModule\App\Support\ExportMoney::format($coupon->total_discount_given ?? '0.00'),
            $coupon->is_stackable ? 'Yes' : 'No',
            $coupon->first_order_only ? 'Yes' : 'No',
            $coupon->is_active ? 'Active' : 'Inactive',
            $this->formatDateTime($coupon->starts_at),
            $this->formatDateTime($coupon->ends_at),
            $coupon->translate('en')?->name ?? 'N/A',
            $coupon->translate('ar')?->name ?? 'N/A',
            $this->formatDateTime($coupon->created_at),
            $this->formatDateTime($coupon->updated_at),
        ];
    }
}
