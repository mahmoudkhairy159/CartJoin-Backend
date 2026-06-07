<?php

declare(strict_types=1);

namespace Modules\HR\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveRequestTypeEnum;

class LeaveRequestFilter extends ModelFilter
{
    /**
     * Search leave requests by driver name, email, or phone through the driver relationship.
     */
    public function search($search)
    {
        return $this->whereHas('driver', function ($query) use ($search) {
            $query->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('phone', 'like', "%$search%");
        })->orWhereHas('approvedBy', function ($query) use ($search) {
            $query->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%");
        });
    }

    /**
     * Search by reason content.
     */
    public function reason($reason)
    {
        return $this->where('reason', 'like', "%$reason%");
    }

    public function hrComments($hrComments)
    {
        return $this->where('hr_comments', 'like', "%$hrComments%");
    }

    /**
     * Filter by specific driver ID.
     */
    public function driverId($driverId)
    {
        return $this->where('driver_id', $driverId);
    }

    /**
     * Filter by leave request status.
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by leave request type.
     */
    public function requestType($type)
    {
        return $this->where('request_type', $type);
    }

    /**
     * Filter by approved by admin ID.
     */
    public function approvedBy($adminId)
    {
        return $this->where('approved_by', $adminId);
    }

    /**
     * Filter by pending status.
     */
    public function pending($bool)
    {
        if ($bool) {
            return $this->where('status', LeaveRequestStatusEnum::PENDING->value);
        }
    }

    /**
     * Filter by approved status.
     */
    public function approved($bool)
    {
        if ($bool) {
            return $this->where('status', LeaveRequestStatusEnum::APPROVED->value);
        }
    }

    /**
     * Filter by rejected status.
     */
    public function rejected($bool)
    {
        if ($bool) {
            return $this->where('status', LeaveRequestStatusEnum::REJECTED->value);
        }
    }

    /**
     * Filter by cancelled status.
     */
    /**
     * Filter by cancelled status.
     */
    public function cancelled($bool)
    {
        if ($bool) {
            return $this->where('status', LeaveRequestStatusEnum::CANCELLED->value);
        }
    }

    /**
     * Filter by annual leave type.
     */
    public function annualLeave($bool)
    {
        if ($bool) {
            return $this->where('request_type', LeaveRequestTypeEnum::ANNUAL_LEAVE->value);
        }
    }

    /**
     * Filter by sick leave type.
     */
    public function sickLeave($bool)
    {
        if ($bool) {
            return $this->where('request_type', LeaveRequestTypeEnum::SICK_LEAVE->value);
        }
    }

    /**
     * Filter by emergency leave type.
     */
    public function emergencyLeave($bool)
    {
        if ($bool) {
            return $this->where('request_type', LeaveRequestTypeEnum::EMERGENCY_LEAVE->value);
        }
    }

    /**
     * Filter by personal leave type.
     */
    public function personalLeave($bool)
    {
        if ($bool) {
            return $this->where('request_type', LeaveRequestTypeEnum::PERSONAL_LEAVE->value);
        }
    }

    /**
     * Filter by date range.
     */
    public function dateRange($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startDate, $endDate] = $range;

            return $this->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q) use ($startDate, $endDate) {
                        $q->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            });
        }

        return $this;
    }

    /**
     * Filter by start date from.
     */
    public function startDateFrom($date)
    {
        return $this->where('start_date', '>=', $date);
    }

    /**
     * Filter by start date to.
     */
    public function startDateTo($date)
    {
        return $this->where('start_date', '<=', $date);
    }

    /**
     * Filter by end date from.
     */
    public function endDateFrom($date)
    {
        return $this->where('end_date', '>=', $date);
    }

    /**
     * Filter by end date to.
     */
    public function endDateTo($date)
    {
        return $this->where('end_date', '<=', $date);
    }

    /**
     * Filter by approved date range.
     */
    public function approvedBetween($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startDate, $endDate] = $range;

            return $this->whereBetween('approved_at', [$startDate, $endDate]);
        }

        return $this;
    }

    /**
     * Filter by approved date from.
     */
    public function approvedFrom($date)
    {
        return $this->where('approved_at', '>=', $date);
    }

    /**
     * Filter by approved date to.
     */
    public function approvedTo($date)
    {
        return $this->where('approved_at', '<=', $date);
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
     * Filter by half day requests.
     */
    public function halfDay($bool)
    {
        if ($bool) {
            return $this->where('is_half_day', 1);
        } else {
            return $this->where('is_half_day', 0);

        }
    }

    /**
     * Filter by total days range.
     */
    public function totalDaysRange($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$min, $max] = $range;

            return $this->whereBetween('total_days', [$min, $max]);
        }

        return $this;
    }

    /**
     * Filter by minimum total days.
     */
    public function minTotalDays($days)
    {
        return $this->where('total_days', '>=', $days);
    }

    /**
     * Filter by maximum total days.
     */
    public function maxTotalDays($days)
    {
        return $this->where('total_days', '<=', $days);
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
     * Filter by approved (has been approved).
     */
    public function approvedOnly()
    {
        return $this->whereNotNull('approved_at');
    }

    /**
     * Filter by not approved (has not been approved).
     */
    public function notApproved()
    {
        return $this->whereNull('approved_at');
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

        return $this->whereBetween(\Illuminate\Support\Facades\DB::raw('MONTH(created_at)'), [$startMonth, $endMonth]);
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
     * Filter by multiple request types.
     */
    public function requestTypes($types)
    {
        if (is_array($types)) {
            return $this->whereIn('request_type', $types);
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
