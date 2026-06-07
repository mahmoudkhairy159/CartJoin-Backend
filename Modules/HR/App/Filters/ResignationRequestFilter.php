<?php

declare(strict_types=1);

namespace Modules\HR\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Support\Facades\DB;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Enums\ResignationRequestTypeEnum;

class ResignationRequestFilter extends ModelFilter
{
    /**
     * Search resignation requests by driver name, email, or phone through the driver relationship.
     */
    public function search($search)
    {
        return $this->whereHas('driver', function ($query) use ($search) {
            $query->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('phone', 'like', "%$search%");
        });
    }

    /**
     * Search by reason content.
     */
    public function reason($reason)
    {
        return $this->where('reason', 'like', "%$reason%");
    }

    /**
     * Search by HR comments content.
     */
    public function hrComments($comments)
    {
        return $this->where('hr_comments', 'like', "%$comments%");
    }

    /**
     * Filter by specific driver ID.
     */
    public function driverId($driverId)
    {
        return $this->where('driver_id', $driverId);
    }

    /**
     * Filter by resignation request status.
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by resignation request type.
     */
    public function resignationType($type)
    {
        return $this->where('resignation_type', $type);
    }

    /**
     * Filter by reviewed by admin ID.
     */
    public function reviewedBy($adminId)
    {
        return $this->where('reviewed_by', $adminId);
    }

    /**
     * Filter by pending status.
     */
    public function pending()
    {
        return $this->where('status', ResignationRequestStatusEnum::PENDING->value);
    }

    /**
     * Filter by approved status.
     */
    public function approved()
    {
        return $this->where('status', ResignationRequestStatusEnum::APPROVED->value);
    }

    /**
     * Filter by rejected status.
     */
    public function rejected()
    {
        return $this->where('status', ResignationRequestStatusEnum::REJECTED->value);
    }

    /**
     * Filter by voluntary resignation type.
     */
    public function voluntary()
    {
        return $this->where('resignation_type', ResignationRequestTypeEnum::VOLUNTARY->value);
    }

    /**
     * Filter by retirement resignation type.
     */
    public function retirement()
    {
        return $this->where('resignation_type', ResignationRequestTypeEnum::RETIREMENT->value);
    }

    /**
     * Filter by end of contract resignation type.
     */
    public function endOfContract()
    {
        return $this->where('resignation_type', ResignationRequestTypeEnum::END_OF_CONTRACT->value);
    }

    /**
     * Filter by last working day range.
     */
    public function lastWorkingDayRange($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startDate, $endDate] = $range;

            return $this->whereBetween('last_working_day', [$startDate, $endDate]);
        }

        return $this;
    }

    /**
     * Filter by last working day from date.
     */
    public function lastWorkingDayFrom($date)
    {
        return $this->where('last_working_day', '>=', $date);
    }

    /**
     * Filter by last working day to date.
     */
    public function lastWorkingDayTo($date)
    {
        return $this->where('last_working_day', '<=', $date);
    }

    /**
     * Filter by reviewed date range.
     */
    public function reviewedBetween($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startDate, $endDate] = $range;

            return $this->whereBetween('reviewed_at', [$startDate, $endDate]);
        }

        return $this;
    }

    /**
     * Filter by reviewed date from.
     */
    public function reviewedFrom($date)
    {
        return $this->where('reviewed_at', '>=', $date);
    }

    /**
     * Filter by reviewed date to.
     */
    public function reviewedTo($date)
    {
        return $this->where('reviewed_at', '<=', $date);
    }

    /**
     * Filter by created date range.
     */
    public function createdBetween($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startDate, $endDate] = $range;

            return $this->whereBetween('created_at', [$startDate, $endDate]);
        }

        return $this;
    }

    /**
     * Filter by created date from.
     */
    public function createdFrom($date)
    {
        return $this->where('created_at', '>=', $date);
    }

    /**
     * Filter by created date to.
     */
    public function createdTo($date)
    {
        return $this->where('created_at', '<=', $date);
    }

    /**
     * Filter by recent days (last N days).
     */
    public function recentDays($days = 30)
    {
        $startDate = now()->subDays($days);

        return $this->where('created_at', '>=', $startDate);
    }

    /**
     * Filter by recent weeks (last N weeks).
     */
    public function recentWeeks($weeks = 4)
    {
        $startDate = now()->subWeeks($weeks);

        return $this->where('created_at', '>=', $startDate);
    }

    /**
     * Filter by recent months (last N months).
     */
    public function recentMonths($months = 3)
    {
        $startDate = now()->subMonths($months);

        return $this->where('created_at', '>=', $startDate);
    }

    /**
     * Filter by current month.
     */
    public function currentMonth()
    {
        return $this->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
    }

    /**
     * Filter by current year.
     */
    public function currentYear()
    {
        return $this->whereYear('created_at', now()->year);
    }

    /**
     * Filter by specific month and year.
     */
    public function monthYear($monthYear)
    {
        if (is_array($monthYear) && count($monthYear) === 2) {
            [$month, $year] = $monthYear;

            return $this->whereMonth('created_at', $month)
                ->whereYear('created_at', $year);
        }

        return $this;
    }

    /**
     * Filter by has attachment.
     */
    public function hasAttachment()
    {
        return $this->whereNotNull('attachment');
    }

    /**
     * Filter by no attachment.
     */
    public function noAttachment()
    {
        return $this->whereNull('attachment');
    }

    /**
     * Filter by has HR comments.
     */
    public function hasHrComments()
    {
        return $this->whereNotNull('hr_comments');
    }

    /**
     * Filter by no HR comments.
     */
    public function noHrComments()
    {
        return $this->whereNull('hr_comments');
    }

    /**
     * Filter by reviewed (has been reviewed).
     */
    public function reviewed()
    {
        return $this->whereNotNull('reviewed_at');
    }

    /**
     * Filter by not reviewed (has not been reviewed).
     */
    public function notReviewed()
    {
        return $this->whereNull('reviewed_at');
    }

    /**
     * Filter by specific quarter.
     */
    public function quarter($quarter)
    {
        if (! in_array($quarter, [1, 2, 3, 4])) {
            return $this;
        }

        $monthRanges = [
            1 => [1, 3],   // Q1: Jan-Mar
            2 => [4, 6],   // Q2: Apr-Jun
            3 => [7, 9],   // Q3: Jul-Sep
            4 => [10, 12], // Q4: Oct-Dec
        ];

        [$startMonth, $endMonth] = $monthRanges[$quarter];

        return $this->whereBetween(DB::raw('MONTH(created_at)'), [$startMonth, $endMonth]);
    }

    /**
     * Filter by multiple statuses.
     */
    public function statuses($statuses)
    {
        if (is_array($statuses)) {
            return $this->whereIn('status', $statuses);
        }

        return $this;
    }

    /**
     * Filter by multiple resignation types.
     */
    public function resignationTypes($types)
    {
        if (is_array($types)) {
            return $this->whereIn('resignation_type', $types);
        }

        return $this;
    }

    /**
     * Filter by multiple driver IDs.
     */
    public function driverIds($driverIds)
    {
        if (is_array($driverIds)) {
            return $this->whereIn('driver_id', $driverIds);
        }

        return $this;
    }
}
