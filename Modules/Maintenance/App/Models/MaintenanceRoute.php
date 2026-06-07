<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Models;

use App\Casts\RequestTimezone;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Maintenance\App\Filters\MaintenanceRouteFilter;
use Modules\Vehicle\App\Models\Vehicle;

class MaintenanceRoute extends Model
{
    use Filterable, HasFactory, TracksUserActionsTrait, UploadFileTrait;

    public const FILES_DIRECTORY = 'maintenance-routes';

    protected $appends = [
        'start_odometer_image_url',
        'end_odometer_image_url',
        'maintenance_receipt_image_url',
    ];

    protected $table = 'maintenance_routes';

    protected $fillable = [
        'type',
        'status',
        'driver_id',
        'vehicle_id',
        'service_center_id',
        'scheduled_maintenance_time',
        'started_at',
        'start_latitude',
        'start_longitude',
        'start_kilometers',
        'start_odometer_image',
        'ended_at',
        'end_latitude',
        'end_longitude',
        'end_kilometers',
        'end_odometer_image',
        'maintenance_receipt_image',
        'reject_reason',
        'notes',
        'reviewed_by',
        'reviewed_at',
        'created_by_id',
        'created_by_type',
    ];

    protected $casts = [
        'type' => ServiceType::class,
        'status' => MaintenanceRouteStatusEnum::class,
        'scheduled_maintenance_time' => RequestTimezone::class,
        'started_at' => RequestTimezone::class,
        'ended_at' => RequestTimezone::class,
        'start_kilometers' => 'integer',
        'end_kilometers' => 'integer',
        'start_latitude' => 'decimal:7',
        'start_longitude' => 'decimal:7',
        'end_latitude' => 'decimal:7',
        'end_longitude' => 'decimal:7',
        'reviewed_at' => 'datetime',

    ];

    protected static function booted(): void
    {
        static::creating(function (self $route): void {
            $route->ensureScheduledMaintenanceTimeForCriticalRoutes();
        });
    }

    public function ensureScheduledMaintenanceTimeForCriticalRoutes(): void
    {
        $rawType = $this->attributes['type'] ?? $this->getRawOriginal('type');
        if ($rawType === null || (int) $rawType !== ServiceType::CRITICAL->value) {
            return;
        }

        $rawScheduled = $this->attributes['scheduled_maintenance_time'] ?? $this->getRawOriginal('scheduled_maintenance_time');
        if ($rawScheduled !== null && $rawScheduled !== '') {
            return;
        }

        $this->attributes['scheduled_maintenance_time'] = now()->toDateTimeString();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function serviceCenter(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class);
    }

    public function modelFilter()
    {
        return $this->provideFilter(MaintenanceRouteFilter::class);
    }

    protected function getStartOdometerImageUrlAttribute(): ?string
    {
        return $this->start_odometer_image ? $this->getFileUrl($this->start_odometer_image) : null;
    }

    protected function getEndOdometerImageUrlAttribute(): ?string
    {
        return $this->end_odometer_image ? $this->getFileUrl($this->end_odometer_image) : null;
    }

    protected function getMaintenanceReceiptImageUrlAttribute(): ?string
    {
        return $this->maintenance_receipt_image ? $this->getFileUrl($this->maintenance_receipt_image) : null;
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
