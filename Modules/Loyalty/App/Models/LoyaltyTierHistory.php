<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyTierHistory extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null; // append-only

    protected $table = 'loyalty_tier_histories';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_account_id', 'prior_tier_id', 'new_tier_id',
        'program_version_id', 'qualification_metric', 'qualification_value',
        'window_start', 'window_end', 'reason', 'effective_from', 'effective_to',
        'evaluation_snapshot',
    ];

    protected $casts = [
        'qualification_metric' => LoyaltyQualificationMetric::class,
        'qualification_value' => 'integer',
        'window_start' => 'datetime',
        'window_end' => 'datetime',
        'effective_from' => 'datetime',
        'effective_to' => 'datetime',
        'evaluation_snapshot' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Loyalty tier history is append-only.'));
        static::deleting(fn () => throw new \LogicException('Loyalty tier history is append-only.'));
    }
}
