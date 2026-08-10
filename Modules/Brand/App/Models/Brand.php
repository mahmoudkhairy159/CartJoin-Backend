<?php

declare(strict_types=1);

namespace Modules\Brand\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Brand\App\Filters\BrandFilter;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Tenant\App\Models\Tenant;

class Brand extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        Translatable,
        UploadFileTrait;

    protected $table = 'brands';

    /**
     * The attributes that can be translated.
     *
     * @var array
     */
    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['image_url'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'tenant_id',
        'image',
        'website_url',
        'is_active',
        'sort_order',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'sort_order' => 'integer',
    ];

    //  is_active constants
    const IS_INACTIVE = 0;

    const IS_ACTIVE = 1;

    /************************************* Query Scopes ***************************************************/

    /**
     * Scope a query to only include active brands.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', self::IS_ACTIVE);
    }

    /************************************* End Query Scopes ***********************************************/

    /**
     * Get the directory used for file uploads related to this model.
     * Required by CustomBaseRepository for image handling.
     */
    public function getFilesDirectory(): string
    {
        return 'brands';
    }

    /********************************** Filterable ********************************************************/

    public function modelFilter(): string
    {
        return $this->provideFilter(BrandFilter::class);
    }

    /********************************** End Filterable ****************************************************/

    /********************************** Accessors *********************************************************/

    /**
     * Resolve the stored logo path to a fully qualified URL.
     */
    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /********************************** End Accessors *****************************************************/

    /********************************** Relationships *****************************************************/

    /**
     * Get the tenant that owns the brand.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the translations for the brand.
     */
    public function translations(): HasMany
    {
        return $this->hasMany(BrandTranslation::class, 'brand_id');
    }

    /********************************** End Relationships *************************************************/
}
