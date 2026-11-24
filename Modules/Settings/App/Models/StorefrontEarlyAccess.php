<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class StorefrontEarlyAccess extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'storefront_early_access';

    protected $fillable = ['tenant_id', 'feature_key', 'opted_in'];

    protected $casts = ['opted_in' => 'boolean'];
}
