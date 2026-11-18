<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class DiscoveryStore extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'discovery_stores';

    protected $guarded = ['id'];
}
