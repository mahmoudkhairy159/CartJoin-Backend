<?php

namespace Modules\Vehicle\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Admin\App\Models\Admin;
use Modules\Vehicle\App\Filters\SpecialOptionFilter;

class SpecialOption extends Model
{
    use Filterable, HasFactory, Translatable, UploadFileTrait;

    public const FILES_DIRECTORY = 'special_options';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public $translatedAttributes = [
        'title',
        'description',
        'slug',
    ];

    protected $fillable = [
        'image',
        'status',
        'order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'vehicle_special_option');
    }

    public function modelFilter()
    {
        return $this->provideFilter(SpecialOptionFilter::class);
    }
}