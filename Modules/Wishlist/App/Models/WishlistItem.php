<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class WishlistItem extends Model
{
    public $timestamps = false;

    public const CREATED_AT = 'added_at';

    protected $table = 'wishlist_items';

    protected $fillable = [
        'wishlist_id',
        'tenant_id',
        'variant_id',
        'added_at',
    ];

    protected $casts = [
        'added_at' => 'datetime',
    ];

    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class, 'wishlist_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
