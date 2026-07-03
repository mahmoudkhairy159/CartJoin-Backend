<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Product\App\Filters\AttributeGroupFilter;
use Modules\Tenant\App\Models\Tenant;

class AttributeGroup extends Model
{
    use Filterable,
        HasFactory,
        TracksUserActionsTrait;

    protected $table = 'attribute_groups';

    protected $fillable = [
        'tenant_id',
        'name',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(AttributeGroupFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(Attribute::class, 'attribute_group_id')
            ->orderBy('sort_order', 'asc');
    }
}
