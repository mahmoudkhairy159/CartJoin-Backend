<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class FeaturePolicyVendorOverride extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'vendor_id', 'feature_key', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];
}
