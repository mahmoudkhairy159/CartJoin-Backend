<?php

namespace Modules\Maintenance\App\Models;

use App\Casts\RequestTimezone;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteTypeEnum;
use Modules\Maintenance\App\Filters\ServiceRouteFilter;
use Modules\Vehicle\App\Models\Vehicle;

class ServiceRoute extends Model
{
    use HasFactory, Filterable, UploadFileTrait;

    public const FILES_DIRECTORY = 'service-routes';

    protected $appends = [
        'start_odometer_image_url',
        'end_odometer_image_url',
        'fuel_receipt_image_url',
        'gas_pump_image_url',
    ];

    protected $table = 'service_routes';

    protected $fillable = [
        'type',
        'status',
        'driver_id',
        'vehicle_id',
        'destination_type',
        'destination_id',
        'started_at',
        'start_latitude',
        'start_longitude',
        'start_kilometers',
        'start_fuel_level',
        'start_odometer_image',
        'ended_at',
        'end_latitude',
        'end_longitude',
        'end_kilometers',
        'end_fuel_level',
        'end_odometer_image',
        'fuel_receipt_image',
        'gas_pump_image',
        'notes',
    ];

    protected $casts = [
        'type' => ServiceRouteTypeEnum::class,
        'status' => ServiceRouteStatusEnum::class,
        'started_at' => RequestTimezone::class,
        'ended_at' => RequestTimezone::class,
        'start_kilometers' => 'integer',
        'end_kilometers' => 'integer',
        'start_latitude' => 'decimal:7',
        'start_longitude' => 'decimal:7',
        'end_latitude' => 'decimal:7',
        'end_longitude' => 'decimal:7',
        'start_fuel_level' => 'integer',
        'end_fuel_level' => 'integer',


    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function destination(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the filter class for this model.
     *
     * @return string
     */
    public function modelFilter()
    {
        return $this->provideFilter(ServiceRouteFilter::class);
    }

    /**
     * Get the start odometer image URL.
     */
    protected function getStartOdometerImageUrlAttribute(): ?string
    {
        return $this->start_odometer_image ? $this->getFileUrl($this->start_odometer_image) : null;
    }

    /**
     * Get the end odometer image URL.
     */
    protected function getEndOdometerImageUrlAttribute(): ?string
    {
        return $this->end_odometer_image ? $this->getFileUrl($this->end_odometer_image) : null;
    }

    /**
     * Get the fuel receipt image URL.
     */
    protected function getFuelReceiptImageUrlAttribute(): ?string
    {
        return $this->fuel_receipt_image ? $this->getFileUrl($this->fuel_receipt_image) : null;
    }

    /**
     * Get the gas pump image URL.
     */
    protected function getGasPumpImageUrlAttribute(): ?string
    {
        return $this->gas_pump_image ? $this->getFileUrl($this->gas_pump_image) : null;
    }
}
