<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class StockWatch extends Model
{
    use BelongsToCurrentTenant;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'user_id', 'variant_id'];
}
