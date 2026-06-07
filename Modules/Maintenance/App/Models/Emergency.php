<?php

namespace Modules\Maintenance\App\Models;

use App\Casts\RequestTimezone;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\Emergency\EmergencyPriority;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;
use Modules\Maintenance\App\Enums\Emergency\SupportType;
use Modules\Maintenance\App\Filters\EmergencyFilter;
use Modules\Trip\App\Models\Trip;
use Modules\Vehicle\App\Models\Vehicle;

class Emergency extends Model
{
    use Filterable, HasFactory, UploadFileTrait;

    public const FILES_DIRECTORY = 'emergencies';

    protected $appends = ['attachment_url'];

    protected function getAttachmentUrlAttribute()
    {
        return $this->attachment ? $this->getFileUrl($this->attachment) : null;
    }

    protected $table = 'emergencies';

    protected $fillable = [
        'trip_id',
        'driver_id',
        'vehicle_id',
        'emergency_code',
        'type',
        'description',
        'latitude',
        'longitude',
        'address',
        'status',
        'priority',
        'replacement_driver_id',
        'replacement_vehicle_id',
        'service_center_id',
        'maintenance_route_id',
        'support_type',
        'support_name',
        'support_phone',
        'attachment',
        'reported_at',
        'acknowledged_at',
        'resolved_at',
        'reviewed_by',
    ];

    protected $casts = [
        'type' => EmergencyType::class,
        'status' => EmergencyStatus::class,
        'priority' => EmergencyPriority::class,
        'support_type' => SupportType::class,
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'reported_at' => RequestTimezone::class,
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',


    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function replacementDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'replacement_driver_id');
    }

    public function replacementVehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'replacement_vehicle_id');
    }

    public function serviceCenter(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class);
    }

    public function maintenanceRoute(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRoute::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public function modelFilter()
    {
        return $this->provideFilter(EmergencyFilter::class);
    }
}
