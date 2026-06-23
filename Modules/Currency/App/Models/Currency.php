<?php

declare(strict_types=1);

namespace Modules\Currency\App\Models;

use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Filters\CurrencyFilter;

class Currency extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'currencies';

    public $translatedAttributes = [
        'name',
    ];

    protected $fillable = [
        'code',
        'symbol',
        'exchange_rate',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'exchange_rate' => 'decimal:6',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CurrencyFilter::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CurrencyTranslation::class, 'currency_id');
    }
}
