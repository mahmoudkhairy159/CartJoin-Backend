<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Filters\ColorFilter;

class Color extends Model
{
    use Filterable, Translatable;

    public $translatedAttributes = ['title'];

    public $translationModel = ColorTranslation::class;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'colors';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    public function modelFilter()
    {
        return $this->provideFilter(ColorFilter::class);
    }
}
