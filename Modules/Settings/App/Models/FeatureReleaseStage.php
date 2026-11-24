<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeatureReleaseStage extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'scheduled_at', 'applied_at', 'policy'];

    protected $casts = [
        'scheduled_at' => 'immutable_datetime',
        'applied_at' => 'immutable_datetime',
        'policy' => 'array',
    ];
}
