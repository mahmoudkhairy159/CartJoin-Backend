<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Filters\PriceListFilter;
use Modules\Tenant\App\Models\Tenant;

class PriceList extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'price_lists';

    protected $fillable = [
        'tenant_id',
        'user_group_id',
        'name',
        'currency_id',
        'is_active',
        'valid_from',
        'valid_to',
    ];

    protected $casts = [

        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PriceListFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class, 'user_group_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class, 'price_list_id');
    }
}
