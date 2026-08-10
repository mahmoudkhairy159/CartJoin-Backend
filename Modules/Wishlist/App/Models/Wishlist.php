<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wishlist\App\Filters\WishlistFilter;

class Wishlist extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'wishlists';

    protected $fillable = [
        'tenant_id',
        'user_id',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(WishlistFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WishlistItem::class, 'wishlist_id');
    }
}
