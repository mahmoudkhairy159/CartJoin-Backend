<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeatureReleaseNotice extends Model
{
    protected $fillable = [
        'release_key', 'revision', 'tenant_ids', 'translations', 'created_by',
        'delivered_at', 'cancelled_at', 'recipient_count',
    ];

    protected $casts = [
        'revision' => 'integer',
        'tenant_ids' => 'array',
        'translations' => 'array',
        'delivered_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
        'recipient_count' => 'integer',
    ];
}
