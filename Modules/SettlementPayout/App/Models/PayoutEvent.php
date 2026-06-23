<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\SettlementPayout\App\Filters\PayoutEventFilter;
use Modules\Tenant\App\Models\Tenant;

class PayoutEvent extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'payout_events';

    protected $fillable = [
        'tenant_id',
        'payout_id',
        'event_type',
        'payload',
        'idempotency_key',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PayoutEventFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id');
    }
}
