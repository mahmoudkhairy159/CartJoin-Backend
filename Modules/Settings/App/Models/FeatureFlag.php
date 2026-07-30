<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Settings\App\Filters\FeatureFlagFilter;
use Modules\Tenant\App\Models\Tenant;

/**
 * A boolean feature flag (REQ-032-005).
 *
 * `tenant_id = null` is the platform-wide default row for a key; a row with a
 * concrete tenant is that tenant's override, which wins during evaluation.
 * Boolean only in v1 — a `rollout_percentage` column can be added later
 * without changing `is_enabled`'s semantics (spec 032, Open Decision #3).
 */
class FeatureFlag extends Model
{
    use Filterable,
        HasFactory,
        TracksUserActionsTrait;

    protected $table = 'feature_flags';

    protected $fillable = [
        'tenant_id',
        'key',
        'is_enabled',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(FeatureFlagFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPlatformWide(): bool
    {
        return $this->tenant_id === null;
    }
}
