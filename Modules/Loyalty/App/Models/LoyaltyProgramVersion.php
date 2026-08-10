<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Tenant\App\Models\Tenant;

/**
 * Immutable program-version snapshot. Historical financial entries reference a
 * version so calculations remain reproducible after policy edits.
 */
class LoyaltyProgramVersion extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null; // immutable after creation

    protected $table = 'loyalty_program_versions';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_program_id', 'version_number',
        'status', 'effective_from', 'effective_to',
        'created_by_type', 'created_by_id', 'approved_by_type', 'approved_by_id',
        'earn_numerator', 'earn_denominator', 'eligible_order_statuses',
        'excluded_product_ids', 'excluded_category_ids', 'excluded_brand_ids', 'excluded_vendor_ids',
        'fund_discount', 'fund_tax', 'fund_shipping', 'fund_fees', 'fund_gift_card', 'fund_loyalty',
        'rounding_mode', 'stacking_order', 'per_order_points_limit', 'daily_account_points_limit',
        'value_numerator', 'value_denominator', 'minimum_redemption_points', 'redemption_increment',
        'percentage_cap', 'amount_cap_minor', 'reservation_ttl_minutes',
        'redeem_discount', 'redeem_tax', 'redeem_shipping', 'redeem_fees', 'stacking_allowed',
        'expiry_days', 'reminder_offset_days', 'restored_points_policy', 'minimum_grace_days',
        'qualification_metric', 'qualification_window_days',
        'first_order_bonus_enabled', 'first_order_bonus_points',
        'referral_bonus_enabled', 'birthday_bonus_enabled', 'review_bonus_enabled',
        'negative_floor', 'adjustment_threshold_points', 'maker_checker_required',
        'daily_earn_limit_per_account', 'preview_rate_limit_per_minute', 'apply_rate_limit_per_minute',
        'tenant_timezone', 'notify_on_earn', 'notify_on_expiry_reminder', 'notify_on_tier_change',
        'tenant_funded', 'tax_treatment',
        'policy_snapshot', 'checksum', 'name', 'description',
    ];

    protected $casts = [
        'status' => LoyaltyProgramVersionStatus::class,
        'qualification_metric' => LoyaltyQualificationMetric::class,
        'effective_from' => 'datetime',
        'effective_to' => 'datetime',
        'eligible_order_statuses' => 'array',
        'excluded_product_ids' => 'array',
        'excluded_category_ids' => 'array',
        'excluded_brand_ids' => 'array',
        'excluded_vendor_ids' => 'array',
        'fund_discount' => 'boolean',
        'fund_tax' => 'boolean',
        'fund_shipping' => 'boolean',
        'fund_fees' => 'boolean',
        'fund_gift_card' => 'boolean',
        'fund_loyalty' => 'boolean',
        'redeem_discount' => 'boolean',
        'redeem_tax' => 'boolean',
        'redeem_shipping' => 'boolean',
        'redeem_fees' => 'boolean',
        'stacking_allowed' => 'boolean',
        'reminder_offset_days' => 'array',
        'first_order_bonus_enabled' => 'boolean',
        'referral_bonus_enabled' => 'boolean',
        'birthday_bonus_enabled' => 'boolean',
        'review_bonus_enabled' => 'boolean',
        'maker_checker_required' => 'boolean',
        'notify_on_earn' => 'boolean',
        'notify_on_expiry_reminder' => 'boolean',
        'notify_on_tier_change' => 'boolean',
        'tenant_funded' => 'boolean',
        'policy_snapshot' => 'array',
        'percentage_cap' => 'decimal:2',
        'amount_cap_minor' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->morphTo();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            $lifecycleFields = [
                'status', 'effective_from', 'effective_to',
                'approved_by_type', 'approved_by_id',
            ];
            if (array_diff(array_keys($version->getDirty()), $lifecycleFields) !== []) {
                throw new \LogicException('Published loyalty program versions are immutable; create a new version.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Loyalty program versions cannot be deleted.'));
    }
}
