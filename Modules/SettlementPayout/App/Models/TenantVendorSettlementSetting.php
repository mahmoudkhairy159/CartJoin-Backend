<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Filters\TenantVendorSettlementSettingFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

/**
 * Per-relationship settlement schedule. One row per (tenant_id, vendor_id).
 * Tenant identity is always resolved from context, never the request body.
 */
class TenantVendorSettlementSetting extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'tenant_vendor_settlement_settings';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'currency_id',
        'cadence',
        'timezone',
        'closing_day',
        'payout_delay_days',
        'minimum_payout_amount',
        'is_enabled',
    ];

    protected $casts = [
        'cadence' => SettlementCadence::class,
        'closing_day' => 'integer',
        'payout_delay_days' => 'integer',
        'minimum_payout_amount' => 'decimal:2',
        'is_enabled' => 'integer',
        'schedule_closed_through' => 'immutable_datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantVendorSettlementSettingFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * The vendor this schedule belongs to. A vendor is a global record — the
     * relationship row that scopes it to a tenant is `tenant_vendors`, not
     * this one — so reading it here carries no cross-tenant risk.
     * Display name is translatable: eager-load `vendor.translations`.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
