<?php

namespace Modules\Vehicle\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Area\App\Models\Country;
use Modules\Vehicle\App\Filters\VehicleModelFilter;

class VehicleModel extends Model
{
    use Filterable, HasFactory, Translatable, UploadFileTrait;

    public const FILES_DIRECTORY = 'models';

    protected $appends = ['base_image_url'];

    protected function getBaseImageUrlAttribute()
    {
        return $this->base_image ? $this->getFileUrl($this->base_image) : null;
    }

    public $translatedAttributes = [
        'title',
        'description',
        'slug',
    ];

    protected $fillable = [
        'vehicle_brand_id',
        'base_image',
        'status',
        'order',
        'country_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

    public function brand()
    {
        return $this->belongsTo(VehicleBrand::class, 'vehicle_brand_id');
    }

    public function types()
    {
        return $this->hasMany(VehicleModelType::class, 'vehicle_model_id');
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function modelFilter()
    {
        return $this->provideFilter(VehicleModelFilter::class);
    }

    public function officials()
    {
        return $this->hasMany(Vehicle::class, 'vehicle_model_id');
    }

    public function images()
    {
        return $this->hasMany(VehicleModelImage::class, 'vehicle_model_id');
    }
}