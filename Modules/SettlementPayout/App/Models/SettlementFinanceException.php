<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReason;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;
use Modules\SettlementPayout\App\Filters\SettlementFinanceExceptionFilter;

final class SettlementFinanceException extends Model
{
    use BelongsToCurrentTenant, Filterable, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $casts = [
        'tenant_id' => 'integer',
        'vendor_id' => 'integer',
        'currency_id' => 'integer',
        'source_id' => 'integer',
        'order_id' => 'integer',
        'order_item_id' => 'integer',
        'reason' => SettlementExceptionReason::class,
        'status' => SettlementExceptionStatus::class,
        'period_start' => 'immutable_datetime',
        'period_end' => 'immutable_datetime',
        'first_detected_at' => 'immutable_datetime',
        'last_detected_at' => 'immutable_datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SettlementFinanceExceptionFilter::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(SettlementFinanceExceptionReview::class, 'exception_id');
    }

    public function latestReview(): HasOne
    {
        return $this->hasOne(SettlementFinanceExceptionReview::class, 'exception_id')->latestOfMany();
    }
}
