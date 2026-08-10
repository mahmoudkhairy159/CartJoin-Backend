<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Area\App\Models\Country;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tax\App\Filters\TaxFilter;
use Modules\Tenant\App\Models\Tenant;

class Tax extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'taxes';

    /**
     * The attributes that can be translated.
     *
     * @var array<int, string>
     */
    public $translatedAttributes = ['name'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tenant_id',
        'code',
        'rate',
        'country_id',
        'is_active',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'rate' => 'decimal:4',
    ];

    // is_active constants
    const IS_INACTIVE = 0;

    const IS_ACTIVE = 1;

    /************************************* Query Scopes ***************************************************/

    /**
     * Scope a query to only include active taxes.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', self::IS_ACTIVE);
    }

    /************************************* End Query Scopes ***********************************************/

    /********************************** Filterable ********************************************************/

    public function modelFilter(): string
    {
        return $this->provideFilter(TaxFilter::class);
    }

    /********************************** End Filterable ****************************************************/

    /********************************** File Directory ****************************************************/

    /**
     * Directory used by the base repository for any file uploads.
     */
    public function getFilesDirectory(): string
    {
        return 'taxes';
    }

    /********************************** Relationships *****************************************************/

    /**
     * Get the tenant that owns the tax.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the country the tax applies to.
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    /********************************** End Relationships *************************************************/
}
