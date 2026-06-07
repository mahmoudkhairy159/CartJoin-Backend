<?php

declare(strict_types=1);

namespace Modules\HR\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\HR\App\Enums\AttachmentTypeEnum;

class PayslipFilter extends ModelFilter
{
    /**
     * Search payslips by driver name, email, or phone through the driver relationship.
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
     * Filter by specific driver ID.
     */
    public function driverId($driverId)
    {
        return $this->where('driver_id', $driverId);
    }

    /**
     * Filter by pay year.
     */
    public function payYear($year)
    {
        return $this->where('pay_year', $year);
    }

    /**
     * Filter by pay month (1-12).
     */
    public function payMonth($month)
    {
        return $this->where('pay_month', $month);
    }

    /**
     * Filter by specific period (year and month).
     */
    public function period($period)
    {
        if (is_array($period) && count($period) === 2) {
            [$year, $month] = $period;
            return $this->where('pay_year', $year)->where('pay_month', $month);
        }

        return $this;
    }

    /**
     * Filter by year range.
     */
    public function yearRange($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startYear, $endYear] = $range;
            return $this->whereBetween('pay_year', [$startYear, $endYear]);
        }

        return $this;
    }

    /**
     * Filter by month range.
     */
    public function monthRange($range)
    {
        if (is_array($range) && count($range) === 2) {
            [$startMonth, $endMonth] = $range;
            return $this->whereBetween('pay_month', [$startMonth, $endMonth]);
        }

        return $this;
    }




    /**
     * Filter by current year.
     */
    public function currentYear()
    {
        return $this->where('pay_year', (int) date('Y'));
    }

    /**
     * Filter by current month.
     */
    public function currentMonth()
    {
        return $this->where('pay_month', (int) date('n'));
    }

    /**
     * Filter by current period (current year and month).
     */
    public function currentPeriod()
    {
        return $this->where('pay_year', (int) date('Y'))
            ->where('pay_month', (int) date('n'));
    }

    /**
     * Filter by recent months (last N months).
     */
    public function recentMonths($months = 6)
    {
        $currentDate = now();
        $startDate = $currentDate->copy()->subMonths($months - 1)->startOfMonth();

        return $this->where(function ($query) use ($startDate, $currentDate) {
            $query->where('pay_year', '>', $startDate->year)
                ->orWhere(function ($q) use ($startDate) {
                    $q->where('pay_year', $startDate->year)
                        ->where('pay_month', '>=', $startDate->month);
                });
        });
    }

    /**
     * Filter by specific quarter.
     */
    public function quarter($quarter)
    {
        if (!in_array($quarter, [1, 2, 3, 4])) {
            return $this;
        }

        $monthRanges = [
            1 => [1, 3],   // Q1: Jan-Mar
            2 => [4, 6],   // Q2: Apr-Jun
            3 => [7, 9],   // Q3: Jul-Sep
            4 => [10, 12], // Q4: Oct-Dec
        ];

        [$startMonth, $endMonth] = $monthRanges[$quarter];
        return $this->whereBetween('pay_month', [$startMonth, $endMonth]);
    }

    /**
     * Filter by created date range.
     */
    public function createdBetween($dates)
    {
        if (is_array($dates) && count($dates) === 2) {
            [$startDate, $endDate] = $dates;
            return $this->whereBetween('created_at', [$startDate, $endDate]);
        }

        return $this;
    }






}
