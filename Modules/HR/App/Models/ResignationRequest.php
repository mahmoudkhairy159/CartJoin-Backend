<?php

declare(strict_types=1);

namespace Modules\HR\App\Models;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Driver\App\Models\Driver;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Enums\ResignationRequestTypeEnum;
use Modules\HR\App\Filters\ResignationRequestFilter;

class ResignationRequest extends Model
{
    use HasFactory, Filterable, UploadFileTrait, TracksUserActionsTrait;

    public const FILES_DIRECTORY = "resignation_requests";

    protected $table = 'resignation_requests';

    protected $fillable = [
        'driver_id',
        'last_working_day',
        'reason',
        'resignation_type',
        'attachment',
        'attachment_type',
        'status',
        'hr_comments',
        'reviewed_by',
        'reviewed_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'last_working_day' => 'date',
        'resignation_type' => ResignationRequestTypeEnum::class,
        'attachment_type' => AttachmentTypeEnum::class,
        'status' => ResignationRequestStatusEnum::class,
        'reviewed_at' => 'datetime',


    ];

    protected $appends = [
        'attachment_url',
        'days_until_last_working_day',
    ];

    /**
     * Get the attachment URL attribute.
     */
    protected function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment ? $this->getFileUrl($this->attachment) : null;
    }





    /**
     * Get days until last working day.
     */
    protected function getDaysUntilLastWorkingDayAttribute()
    {
        if (!$this->last_working_day) {
            return null;
        }

        return Carbon::now()->diffInDays($this->last_working_day, false);
    }

    /**
     * Get the driver that owns the resignation request.
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /**
     * Get the admin who reviewed the resignation request.
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    /**
     * Apply the filter to the model.
     */
    public function modelFilter()
    {
        return $this->provideFilter(ResignationRequestFilter::class);
    }

    /**
     * Scope a query to only include resignation requests for a specific driver.
     */
    public function scopeForDriver($query, int $driverId)
    {
        return $query->where('driver_id', $driverId);
    }

    /**
     * Scope a query to only include resignation requests with a specific status.
     */
    public function scopeWithStatus($query, ResignationRequestStatusEnum $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include pending resignation requests.
     */
    public function scopePending($query)
    {
        return $query->where('status', ResignationRequestStatusEnum::PENDING);
    }

    /**
     * Scope a query to only include approved resignation requests.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', ResignationRequestStatusEnum::APPROVED);
    }

    /**
     * Scope a query to only include rejected resignation requests.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', ResignationRequestStatusEnum::REJECTED);
    }

    /**
     * Scope a query to only include resignation requests of a specific type.
     */
    public function scopeOfType($query, ResignationRequestTypeEnum $type)
    {
        return $query->where('resignation_type', $type);
    }

    /**
     * Scope a query to only include voluntary resignation requests.
     */
    public function scopeVoluntary($query)
    {
        return $query->where('resignation_type', ResignationRequestTypeEnum::VOLUNTARY);
    }

    /**
     * Scope a query to only include retirement resignation requests.
     */
    public function scopeRetirement($query)
    {
        return $query->where('resignation_type', ResignationRequestTypeEnum::RETIREMENT);
    }

    /**
     * Scope a query to only include end of contract resignation requests.
     */
    public function scopeEndOfContract($query)
    {
        return $query->where('resignation_type', ResignationRequestTypeEnum::END_OF_CONTRACT);
    }

    /**
     * Scope a query to only include resignation requests reviewed by a specific admin.
     */
    public function scopeReviewedBy($query, int $adminId)
    {
        return $query->where('reviewed_by', $adminId);
    }

    /**
     * Scope a query to only include resignation requests reviewed between dates.
     */
    public function scopeReviewedBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('reviewed_at', [$startDate, $endDate]);
    }

    /**
     * Scope a query to only include resignation requests with last working day between dates.
     */
    public function scopeLastWorkingDayBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('last_working_day', [$startDate, $endDate]);
    }

    /**
     * Scope a query to only include resignation requests created between dates.
     */
    public function scopeCreatedBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Check if the resignation request can be approved.
     */
    public function canBeApproved(): bool
    {
        return $this->status === ResignationRequestStatusEnum::PENDING;
    }

    /**
     * Check if the resignation request can be rejected.
     */
    public function canBeRejected(): bool
    {
        return $this->status === ResignationRequestStatusEnum::PENDING;
    }

    /**
     * Check if the resignation request can be edited.
     */
    public function canBeEdited(): bool
    {
        return $this->status === ResignationRequestStatusEnum::PENDING;
    }

    /**
     * Check if the resignation request can be deleted.
     */
    public function canBeDeleted(): bool
    {
        return $this->status === ResignationRequestStatusEnum::PENDING;
    }

    /**
     * Approve the resignation request.
     */
    public function approve(int $reviewedBy, ?string $hrComments = null): bool
    {


        return $this->update([
            'status' => ResignationRequestStatusEnum::APPROVED,
            'hr_comments' => $hrComments,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Reject the resignation request.
     */
    public function reject(int $reviewedBy, ?string $hrComments = null): bool
    {


        return $this->update([
            'status' => ResignationRequestStatusEnum::REJECTED,
            'hr_comments' => $hrComments,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Get the review status as a human-readable string.
     */
    public function getReviewStatus(): string
    {
        if (!$this->reviewed_at) {
            return 'Not Reviewed';
        }

        // RequestTimezone cast returns a string, so we need to parse it to Carbon
        $reviewedAt = is_string($this->reviewed_at)
            ? Carbon::parse($this->reviewed_at)
            : $this->reviewed_at;

        return $this->status->label() . ' on ' . $reviewedAt;
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        static::bootTracksUserActions();
    }
}