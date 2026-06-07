<?php

namespace Modules\Vehicle\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Vehicle\App\Filters\VehicleModelTypeFilter;

class VehicleModelType extends Model
{
    use Filterable, HasFactory, Translatable;

    public $translatedAttributes = [
        'title',
        'description',
        'slug',
    ];

    protected $fillable = [
        'vehicle_brand_id',
        'vehicle_model_id',
        'status',
        'order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

    public function brand()
    {
        return $this->belongsTo(VehicleBrand::class, 'vehicle_brand_id');
    }

    public function model()
    {
        return $this->belongsTo(VehicleModel::class, 'vehicle_model_id');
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
        return $this->provideFilter(VehicleModelTypeFilter::class);
    }
}