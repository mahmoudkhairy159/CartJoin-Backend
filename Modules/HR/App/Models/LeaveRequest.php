<?php

declare(strict_types=1);

namespace Modules\HR\App\Models;

use App\Casts\RequestTimezone;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Driver\App\Models\Driver;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveRequestTypeEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;
use Modules\HR\App\Filters\LeaveRequestFilter;

class LeaveRequest extends Model
{
    use Filterable, HasFactory, TracksUserActionsTrait, UploadFileTrait;

    public const FILES_DIRECTORY = 'leave_requests';

    protected $table = 'leave_requests';

    protected $fillable = [
        'driver_id',
        'type',
        'request_type',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'is_half_day',
        'total_days',
        'reason',
        'status',
        'attachment',
        'attachment_type',
        'hr_comments',
        'approved_by',
        'approved_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'type' => LeaveTypeEnum::class,
        'request_type' => LeaveRequestTypeEnum::class,
        'status' => LeaveRequestStatusEnum::class,
        'is_half_day' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
        'start_time' => RequestTimezone::class,
        'end_time' => RequestTimezone::class,
        'attachment_type' => AttachmentTypeEnum::class,
        'approved_at' => 'datetime',
    ];




    protected $appends = [
        'attachment_url',
        'duration_in_days',
    ];

    /**
     * Get the attachment URL attribute.
     */
    protected function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment ? $this->getFileUrl($this->attachment) : null;
    }

    /**
     * Get duration in days (for display purposes).
     */
    protected function getDurationInDaysAttribute(): int
    {
        return $this->total_days;
    }

    // Relationships

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    /**
     * Apply the filter to the model.
     */
    public function modelFilter()
    {
        return $this->provideFilter(LeaveRequestFilter::class);
    }

    /**
     * Scope a query to only include leave requests for a specific driver.
     */
    public function scopeForDriver($query, int $driverId)
    {
        return $query->where('driver_id', $driverId);
    }

    /**
     * Scope a query to only include leave requests with a specific status.
     */
    public function scopeWithStatus($query, LeaveRequestStatusEnum $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include pending leave requests.
     */
    public function scopePending($query)
    {
        return $query->where('status', LeaveRequestStatusEnum::PENDING);
    }

    /**
     * Scope a query to only include approved leave requests.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', LeaveRequestStatusEnum::APPROVED);
    }

    /**
     * Scope a query to only include rejected leave requests.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', LeaveRequestStatusEnum::REJECTED);
    }

    /**
     * Scope a query to only include cancelled leave requests.
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', LeaveRequestStatusEnum::CANCELLED);
    }

    /**
     * Scope a query to only include leave requests of a specific type.
     */
    public function scopeOfType($query, LeaveRequestTypeEnum $type)
    {
        return $query->where('request_type', $type);
    }

    /**
     * Scope a query to only include annual leave requests.
     */
    public function scopeAnnualLeave($query)
    {
        return $query->where('request_type', LeaveRequestTypeEnum::ANNUAL_LEAVE);
    }

    /**
     * Scope a query to only include sick leave requests.
     */
    public function scopeSickLeave($query)
    {
        return $query->where('request_type', LeaveRequestTypeEnum::SICK_LEAVE);
    }

    /**
     * Scope a query to only include emergency leave requests.
     */
    public function scopeEmergencyLeave($query)
    {
        return $query->where('request_type', LeaveRequestTypeEnum::EMERGENCY_LEAVE);
    }

    /**
     * Scope a query to only include personal leave requests.
     */
    public function scopePersonalLeave($query)
    {
        return $query->where('request_type', LeaveRequestTypeEnum::PERSONAL_LEAVE);
    }

    /**
     * Scope a query to only include half-day leave requests.
     */
    public function scopeHalfDay($query)
    {
        return $query->where('is_half_day', true);
    }

    /**
     * Scope a query to only include full-day leave requests.
     */
    public function scopeFullDay($query)
    {
        return $query->where('is_half_day', false);
    }

    /**
     * Scope a query to only include leave requests with overlapping dates.
     */
    public function scopeOverlappingDates($query, $startDate, $endDate)
    {
        return $query->where(function ($q) use ($startDate, $endDate) {
            $q->whereBetween('start_date', [$startDate, $endDate])
                ->orWhereBetween('end_date', [$startDate, $endDate])
                ->orWhere(function ($query) use ($startDate, $endDate) {
                    $query->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
                });
        });
    }

    /**
     * Scope a query to only include leave requests approved by a specific admin.
     */
    public function scopeApprovedBy($query, int $adminId)
    {
        return $query->where('approved_by', $adminId);
    }

    /**
     * Scope a query to only include leave requests approved between dates.
     */
    public function scopeApprovedBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('approved_at', [$startDate, $endDate]);
    }

    /**
     * Scope a query to only include leave requests created between dates.
     */
    public function scopeCreatedBetween($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Scope a query to only include leave requests for a specific date range.
     */
    public function scopeForDateRange($query, $startDate, $endDate)
    {
        return $query->where(function ($q) use ($startDate, $endDate) {
            $q->whereBetween('start_date', [$startDate, $endDate])
                ->orWhereBetween('end_date', [$startDate, $endDate])
                ->orWhere(function ($subQuery) use ($startDate, $endDate) {
                    $subQuery->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
                });
        });
    }

    /**
     * Check if the leave request can be approved.
     */
    public function canBeApproved(): bool
    {
        return $this->status === LeaveRequestStatusEnum::PENDING;
    }

    /**
     * Check if the leave request can be rejected.
     */
    public function canBeRejected(): bool
    {
        return $this->status === LeaveRequestStatusEnum::PENDING;
    }

    /**
     * Check if the leave request can be cancelled.
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, [LeaveRequestStatusEnum::PENDING, LeaveRequestStatusEnum::APPROVED]);
    }

    /**
     * Check if the leave request can be edited.
     */
    public function canBeEdited(): bool
    {
        return $this->status === LeaveRequestStatusEnum::PENDING;
    }

    /**
     * Check if the leave request can be deleted.
     */
    public function canBeDeleted(): bool
    {
        return $this->status === LeaveRequestStatusEnum::PENDING;
    }

    /**
     * Approve the leave request.
     */
    public function approve(int $approvedBy, ?string $hrComments = null): bool
    {
        return $this->update([
            'status' => LeaveRequestStatusEnum::APPROVED,
            'approved_by' => $approvedBy,
            'approved_at' => now(),
            'hr_comments' => $hrComments,
        ]);
    }

    /**
     * Reject the leave request.
     */
    public function reject(int $approvedBy, ?string $hrComments = null): bool
    {
        return $this->update([
            'status' => LeaveRequestStatusEnum::REJECTED,
            'approved_by' => $approvedBy,
            'approved_at' => now(),
            'hr_comments' => $hrComments,
        ]);
    }

    /**
     * Cancel the leave request.
     */
    public function cancel(): bool
    {
        return $this->update([
            'status' => LeaveRequestStatusEnum::CANCELLED,
        ]);
    }

    /**
     * Get the approval status as a human-readable string.
     */
    public function getApprovalStatus(): string
    {
        if (! $this->approved_at) {
            return 'Not Reviewed';
        }

        return $this->status->label() . ' on ' . $this->approved_at;
    }

    /**
     * Check if the leave request is currently active (started but not ended).
     */
    public function isActive(): bool
    {
        $today = now()->toDateString();

        return $this->start_date <= $today && $this->end_date >= $today;
    }

    /**
     * Check if the leave request is upcoming.
     */
    public function isUpcoming(): bool
    {
        $today = now()->toDateString();

        return $this->start_date > $today;
    }

    /**
     * Check if the leave request is past.
     */
    public function isPast(): bool
    {
        $today = now()->toDateString();

        return $this->end_date < $today;
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        static::bootTracksUserActions();
    }

    public function approvedBy()
    {
        return $this->belongsTo(Admin::class, 'approved_by', 'id');
    }
}
