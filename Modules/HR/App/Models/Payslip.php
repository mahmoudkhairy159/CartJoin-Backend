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
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Filters\PayslipFilter;

class Payslip extends Model
{
    use HasFactory, Filterable, UploadFileTrait, TracksUserActionsTrait;

    public const FILES_DIRECTORY = "payslips";

    protected $table = 'payslips';

    protected $fillable = [
        'driver_id',
        'pay_year',
        'pay_month',
        'attachment',
        'attachment_type',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'pay_year' => 'integer',
        'pay_month' => 'integer',
        'attachment_type' => AttachmentTypeEnum::class,


    ];

    protected $appends = [
        'attachment_url',
        'month_name',
        'formatted_period',
    ];

    /**
     * Get the attachment URL attribute.
     */
    protected function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment ? $this->getFileUrl($this->attachment) : null;
    }

    /**
     * Get the month name attribute.
     */
    protected function getMonthNameAttribute(): string
    {
        return Carbon::create()->month($this->pay_month)->format('F');
    }

    /**
     * Get the formatted period attribute (e.g., "January 2024").
     */
    protected function getFormattedPeriodAttribute(): string
    {
        return $this->month_name . ' ' . $this->pay_year;
    }

    /**
     * Get the driver that owns the payslip.
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }



    /**
     * Apply the filter to the model.
     */
    public function modelFilter()
    {
        return $this->provideFilter(PayslipFilter::class);
    }

    /**
     * Scope a query to only include payslips for a specific year.
     */
    public function scopeForYear($query, int $year)
    {
        return $query->where('pay_year', $year);
    }

    /**
     * Scope a query to only include payslips for a specific month.
     */
    public function scopeForMonth($query, int $month)
    {
        return $query->where('pay_month', $month);
    }

    /**
     * Scope a query to only include payslips for a specific driver.
     */
    public function scopeForDriver($query, int $driverId)
    {
        return $query->where('driver_id', $driverId);
    }

    /**
     * Scope a query to only include payslips for a specific period.
     */
    public function scopeForPeriod($query, int $year, int $month)
    {
        return $query->where('pay_year', $year)->where('pay_month', $month);
    }


    /**
     * Check if the payslip is for the current month and year.
     */
    public function isCurrentPeriod(): bool
    {
        return $this->pay_year === (int) date('Y') && $this->pay_month === (int) date('n');
    }

    /**
     * Check if the payslip is for a specific period.
     */
    public function isForPeriod(int $year, int $month): bool
    {
        return $this->pay_year === $year && $this->pay_month === $month;
    }

    /**
     * Get the payslip period as a Carbon date.
     */
    public function getPeriodAsDate(): Carbon
    {
        return Carbon::create($this->pay_year, $this->pay_month, 1);
    }

    /**
     * Get the next month's payslip for the same driver.
     */
    public function getNextMonthPayslip(): ?self
    {
        $nextMonth = $this->getPeriodAsDate()->addMonth();

        return static::where('driver_id', $this->driver_id)
            ->where('pay_year', $nextMonth->year)
            ->where('pay_month', $nextMonth->month)
            ->first();
    }

    /**
     * Get the previous month's payslip for the same driver.
     */
    public function getPreviousMonthPayslip(): ?self
    {
        $previousMonth = $this->getPeriodAsDate()->subMonth();

        return static::where('driver_id', $this->driver_id)
            ->where('pay_year', $previousMonth->year)
            ->where('pay_month', $previousMonth->month)
            ->first();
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