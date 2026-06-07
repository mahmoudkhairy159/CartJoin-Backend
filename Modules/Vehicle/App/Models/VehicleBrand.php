<?php

namespace Modules\Vehicle\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Area\App\Models\Country;
use Modules\Vehicle\App\Filters\VehicleBrandFilter;

class VehicleBrand extends Model
{
    use Filterable, HasFactory, Translatable, UploadFileTrait;

    public const FILES_DIRECTORY = 'brands';

    protected $appends = ['logo_white_url', 'logo_black_url'];

    protected function getLogoWhiteUrlAttribute()
    {
        return $this->logo_white ? $this->getFileUrl($this->logo_white) : null;
    }

    protected function getLogoBlackUrlAttribute()
    {
        return $this->logo_black ? $this->getFileUrl($this->logo_black) : null;
    }

    public $translatedAttributes = [
        'title',
        'description',
        'slug',
    ];

    protected $fillable = [
        'logo_white',
        'logo_black',
        'status',
        'order',
        'country_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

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
        return $this->provideFilter(VehicleBrandFilter::class);
    }

    public function models()
    {
        return $this->hasMany(VehicleModel::class, 'vehicle_brand_id');
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class, 'vehicle_brand_id');
    }
}