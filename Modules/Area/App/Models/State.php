<?php

namespace Modules\Area\App\Models;

use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Admin\App\Models\Admin;
use Modules\Area\App\Filters\StateFilter;

class State extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        SoftDeletes,
        Translatable;

    protected $table = 'states';

    /**
     * The attributes that can be translated.
     *
     * @var array
     */
    public $translatedAttributes = ['name'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'code',
        'longitude',
        'latitude',
        'is_active',
        'created_by',
        'updated_by',
        'country_id',
    ];

    protected $casts = [];

    //  is_active constants
    const IS_INACTIVE = 0;

    const IS_ACTIVE = 1;

    /************************************* Query Scopes ***************************************************/

    /**
     * Scope a query to only include active states.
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

    public function modelFilter()
    {
        return $this->provideFilter(StateFilter::class);
    }

    /********************************** End Filterable ****************************************************/

    /********************************** Relationships *****************************************************/

    /**
     * Get the cities associated with the state.
     *
     * @return HasMany
     */
    public function cities()
    {
        return $this->hasMany(City::class);
    }

    /**
     * Get the country associated with the state.
     *
     * @return BelongsTo
     */
    public function country()
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    /**
     * Get the admin who created the state.
     *
     * @return BelongsTo
     */
    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /**
     * Get the admin who updated the state.
     *
     * @return BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    /**
     * Get the users associated with the state through cities.
     *
     * @return HasManyThrough
     */
    // public function users()
    // {
    //     return $this->hasManyThrough(
    //         User::class,     // Final destination model
    //         City::class,     // Intermediate model
    //         'state_id',      // Foreign key on cities table
    //         'city_id',       // Foreign key on users table
    //         'id',            // Local key on states table
    //         'id'             // Local key on cities table
    //     );
    // }

    /********************************** End Relationships *************************************************/
}
