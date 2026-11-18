<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class FeaturePolicyDefault extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'feature_key', 'master_enabled', 'default_enabled'];

    protected $casts = ['master_enabled' => 'boolean', 'default_enabled' => 'boolean'];
}
