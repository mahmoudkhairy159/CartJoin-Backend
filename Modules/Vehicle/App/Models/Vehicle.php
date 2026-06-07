<?php

namespace Modules\Vehicle\App\Models;

use App\Casts\RequestTimezone;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\App\Models\Admin;
use Modules\Area\App\Models\Country;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceRoute;
use Modules\Vehicle\App\Enums\GearBoxEnum;
use Modules\Vehicle\App\Enums\VehicleBodyTypeEnum;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;
use Modules\Vehicle\App\Filters\VehicleFilter;

class Vehicle extends Model
{
    use Filterable, HasFactory, UploadFileTrait;

    public const FILES_DIRECTORY = 'vehicles';

    protected $appends = ['base_image_url', 'rating'];

    protected function getBaseImageUrlAttribute()
    {
        return $this->base_image ? $this->getFileUrl($this->base_image) : null;
    }

    protected $fillable = [
        'driver_id',
        'vehicle_brand_id',
        'vehicle_model_id',
        'vehicle_model_type_id',
        'country_id',
        'year',
        'body_type',
        'fuel_type',
        'gearbox',
        'status',
        'is_owned',
        'base_image',
        'created_by',
        'updated_by',
        'plate_number',
        'capacity',
        'insurance_expiry',
        'registration_expiry',
        'current_mileage',
        'special_options', // JSON e.g. {"gps": true, "bluetooth": true}
        // Location tracking
        'current_latitude',
        'current_longitude',
        'current_fix_at',
    ];

    protected $casts = [
        'year' => 'integer',
        'body_type' => VehicleBodyTypeEnum::class,
        'fuel_type' => 'integer',
        'gearbox' => GearBoxEnum::class,
        'status' => VehicleStatusEnum::class,
        'is_owned' => 'integer',
        'capacity' => 'integer',
        'current_mileage' => 'integer',
        'special_options' => 'array',
        'insurance_expiry' => 'date',
        'registration_expiry' => 'date',
        'current_latitude' => 'decimal:8',
        'current_longitude' => 'decimal:8',
        'current_fix_at' => RequestTimezone::class,

    ];

    public function vehicleBrand()
    {
        return $this->belongsTo(VehicleBrand::class, 'vehicle_brand_id');
    }

    public function vehicleModel()
    {
        return $this->belongsTo(VehicleModel::class, 'vehicle_model_id');
    }

    public function vehicleModelType()
    {

        return $this->belongsTo(VehicleModelType::class, 'vehicle_model_type_id');
    }

    public function images()
    {
        return $this->hasMany(VehicleImage::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }


    public function serviceRoutes(): HasMany
    {
        return $this->hasMany(ServiceRoute::class);
    }

    public function maintenanceRoutes(): HasMany
    {
        return $this->hasMany(MaintenanceRoute::class);
    }

    public function specialOptions(): BelongsToMany
    {
        return $this->belongsToMany(SpecialOption::class, 'vehicle_special_option');
    }

    public function modelFilter()
    {
        return $this->provideFilter(VehicleFilter::class);
    }

    /**
     * Check if the vehicle official should use custom images or model images
     */
    public function shouldUseCustomImages(): bool
    {
        return $this->has_custom_media;
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function lastMaintenanceRoute()
    {
        return $this->hasMany(MaintenanceRoute::class)->where('status', MaintenanceRouteStatusEnum::COMPLETED->value)->orderBy('ended_at', 'desc');
    }

    /**
     * Scope a query to only include vehicles with recent location updates.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeWithRecentLocation($query, int $minutes = 5)
    {
        return $query->where('current_fix_at', '>=', now()->subMinutes($minutes));
    }

    /**
     * Get the current location of the vehicle as an array.
     */
    public function currentLocation(): ?array
    {
        if (! $this->current_latitude || ! $this->current_longitude) {
            return null;
        }

        return [
            'latitude' => (float) $this->current_latitude,
            'longitude' => (float) $this->current_longitude,
            'current_fix_at' => $this->current_fix_at,
        ];
    }

    /**
     * Update the current location of the vehicle.
     */
    public function updateCurrentLocation(float $latitude, float $longitude, ?string $timestamp = null): bool
    {
        return $this->update([
            'current_latitude' => $latitude,
            'current_longitude' => $longitude,
            'current_fix_at' => $timestamp ?? now(),
        ]);
    }

    /**
     * Check if the vehicle has a current location.
     */
    public function hasCurrentLocation(): bool
    {
        return ! is_null($this->current_latitude) && ! is_null($this->current_longitude);
    }

    /**
     * Scope a query to only include vehicles that are available at the given date and time.
     * A vehicle is considered unavailable if it has conflicts with:
     * - Trips (SCHEDULED or IN_PROGRESS status) on the same date/time
     * - Service routes (IN_PROGRESS status) that overlap with the requested time
     * - Maintenance routes (APPROVED or IN_PROGRESS status) that overlap with the requested time
     *
     * Naive date/time values use the request timezone ({@see \App\Http\Middleware\SetTimezone} / X-Timezone),
     * same as {@see \App\Casts\RequestTimezone} and {@see \Modules\Core\App\Services\ResourceScheduleConflictService::legacyInstantToUtcRange()}.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string|\DateTimeInterface  $date  The date (Y-m-d format) or datetime
     * @param  string|null  $time  The time (H:i:s format). If null, $date is treated as a full datetime (or date-only → start of day in X-Timezone)
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeAvailable($query, string|\DateTimeInterface $date, ?string $time = null)
    {
        $service = app(\Modules\Core\App\Services\ResourceScheduleConflictService::class);
        [$start, $end] = $service->legacyInstantToUtcRange($date, $time);

        return $service->applyVehicleAvailableConstraints($query, $start, $end, null);
    }

    public function getRatingAttribute()
    {
        $avg = $this->feedbacks()->avg('vehicle_rating');

        return $avg !== null
            ? round((float) $avg, 2)
            : 0.00;
    }
}
