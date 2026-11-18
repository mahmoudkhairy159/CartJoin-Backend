<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class DiscoveryOffer extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'discovery_offers';

    protected $guarded = ['id'];

    protected $casts = ['public_payload' => 'array', 'synced_at' => 'datetime'];
}
