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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Filters\PriceListFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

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
        'audience_type',
        'priority',
        'name',
        'currency_id',
        'is_active',
        'valid_from',
        'valid_to',
    ];

    protected $casts = [
        'audience_type' => PriceListAudience::class,
        'priority' => 'integer',
        'revision' => 'integer',
        'is_active' => 'boolean',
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

    public function tenantSettings(): BelongsTo
    {
        return $this->belongsTo(TenantSetting::class, 'tenant_id', 'tenant_id');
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

    public function versions(): HasMany
    {
        return $this->hasMany(PriceListVersion::class)->whereExists(self::versionOwner(...));
    }

    public function effectiveVersion(): HasOne
    {
        $cutoff = PriceListVersion::utcTimestamp(now());

        return $this->hasOne(PriceListVersion::class)->ofMany(
            ['activates_at' => 'max', 'id' => 'max'],
            fn ($query) => $query->whereExists(self::versionOwner(...))->whereNotNull('published_at')->whereNull('cancelled_at')->where('activates_at', '<=', $cutoff),
        );
    }

    /** Admin queries span stores. A legacy version may only describe its own store's header. */
    private static function versionOwner(Builder $owner): void
    {
        $owner->selectRaw('1')->from('price_lists as version_owner')
            ->whereColumn('version_owner.id', 'price_list_versions.price_list_id')
            ->whereColumn('version_owner.tenant_id', 'price_list_versions.tenant_id');
    }
}
