<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Settings\App\Enums\FeatureReleaseStatus;

final class FeatureReleaseRollout extends Model
{
    protected $fillable = [
        'feature_release_id', 'status', 'approval_required', 'immediate', 'requested_by', 'approved_by',
        'reason', 'baseline_policy', 'next_stage_at', 'completed_at', 'attempts', 'last_error',
    ];

    protected $casts = [
        'status' => FeatureReleaseStatus::class,
        'approval_required' => 'boolean',
        'immediate' => 'boolean',
        'requested_by' => 'integer',
        'approved_by' => 'integer',
        'baseline_policy' => 'array',
        'next_stage_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'attempts' => 'integer',
    ];

    public function stages(): HasMany
    {
        return $this->hasMany(FeatureReleaseStage::class)->orderBy('position');
    }
}
