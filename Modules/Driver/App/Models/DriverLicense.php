<?php

declare(strict_types=1);

namespace Modules\Driver\App\Models;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DriverLicense extends Model
{
    use HasFactory, UploadFileTrait;

    public const FILES_DIRECTORY = 'driver_license';

    protected $table = 'driver_licenses';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected $fillable = [
        'driver_id',
        'image',
        'license_number',
        'issue_date',
        'expiry_date',
        'plate_type',
        'issuing_authority',
        'license_class',
        'restrictions',
        'is_valid',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'expiry_date' => 'date',
        'is_valid' => 'boolean',
        'restrictions' => 'array',
        'plate_type' => 'array',
        'license_class' => 'array',
    ];

    /**
     * Get the driver that owns the license.
     */
    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}
