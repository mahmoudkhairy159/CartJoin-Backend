<?php

namespace Modules\Vehicle\App\Models;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;

class VehicleModelImage extends Model
{
    use HasFactory, UploadFileTrait;

    public const FILES_DIRECTORY = 'vehicle-models';

    protected $fillable = [
        'vehicle_model_id',
        'image',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public function vehicleModel()
    {
        return $this->belongsTo(VehicleModel::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }
}