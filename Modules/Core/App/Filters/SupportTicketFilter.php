<?php

namespace Modules\Core\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Driver\App\Models\Driver;
use Modules\User\App\Models\User;

class SupportTicketFilter extends ModelFilter
{
    /**
     * Search filter for support tickets.
     * Searches in description, response, and creator information.
     *
     * @param  string  $search
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->where('description', 'like', "%$search%")
                ->orWhere('response', 'like', "%$search%")
                ->orWhere(function ($query) use ($search) {
                    // Search in User creators
                    $query->where('created_by_type', User::class)
                        ->whereExists(function ($q) use ($search) {
                            $q->selectRaw(1)
                                ->from('users')
                                ->whereColumn('users.id', 'support_tickets.created_by_id')
                                ->where(function ($subQuery) use ($search) {
                                    $subQuery->where('users.name', 'like', "%$search%")
                                        ->orWhere('users.email', 'like', "%$search%")
                                        ->orWhere('users.phone', 'like', "%$search%");
                                });
                        });
                })
                ->orWhere(function ($query) use ($search) {
                    // Search in Driver creators
                    $query->where('created_by_type', Driver::class)
                        ->whereExists(function ($q) use ($search) {
                            $q->selectRaw(1)
                                ->from('drivers')
                                ->whereColumn('drivers.id', 'support_tickets.created_by_id')
                                ->where(function ($subQuery) use ($search) {
                                    $subQuery->where('drivers.name', 'like', "%$search%")
                                        ->orWhere('drivers.email', 'like', "%$search%")
                                        ->orWhere('drivers.phone', 'like', "%$search%");
                                });
                        });
                })
                ->orWhereHas('reviewedBy', function ($query) use ($search) {
                    $query->where('name', 'like', "%$search%")
                        ->orWhere('email', 'like', "%$search%")
                        ->orWhere('username', 'like', "%$search%");
                });
        });
    }

    /**
     * Filter by status.
     *
     * @param  string|array  $status
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function status($status)
    {
        if (is_array($status)) {
            return $this->whereIn('status', $status);
        }

        return $this->where('status', $status);
    }

    /**
     * Filter by creator type (User or Driver).
     * Supports both created_by_type and createdByType parameter names.
     *
     * @param  string  $type
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function createdByType($type)
    {
        if ($type === 'user') {
            return $this->where('created_by_type', User::class);
        } elseif ($type === 'driver') {
            return $this->where('created_by_type', Driver::class);
        }
    }

    /**
     * Filter by creator type (User or Driver) - alias for createdByType.
     *
     * @param  string  $type
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function created_by_type($type)
    {
        return $this->createdByType($type);
    }

    /**
     * Filter by creator ID.
     * Supports both created_by_id and createdById parameter names.
     *
     * @param  int  $id
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function createdById($id)
    {
        return $this->where('created_by_id', $id);
    }

    /**
     * Filter by creator ID - alias for createdById.
     *
     * @param  int  $id
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function created_by_id($id)
    {
        return $this->createdById($id);
    }

    /**
     * Filter by reviewed by admin ID.
     *
     * @param  int  $adminId
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function reviewedBy($adminId)
    {
        return $this->where('reviewed_by', $adminId);
    }

    /**
     * Filter tickets that have been reviewed.
     *
     * @param  bool  $reviewed
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function reviewed($reviewed)
    {
        if ($reviewed) {
            return $this->whereNotNull('reviewed_by');
        }

        return $this->whereNull('reviewed_by');
    }

    /**
     * Filter tickets that have a response.
     *
     * @param  bool  $hasResponse
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function hasResponse($hasResponse)
    {
        if ($hasResponse) {
            return $this->whereNotNull('response');
        }

        return $this->whereNull('response');
    }

    /**
     * Filter by submitted status.
     *
     * @param  bool  $submitted
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function submitted($submitted)
    {
        if ($submitted) {
            return $this->where('status', SupportTicketStatus::SUBMITTED->value);
        }
    }

    /**
     * Filter by reviewing status.
     *
     * @param  bool  $reviewing
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function reviewing($reviewing)
    {
        if ($reviewing) {
            return $this->where('status', SupportTicketStatus::REVIEWING->value);
        } else {
            return $this->where('status', '!=', SupportTicketStatus::REVIEWING->value);
        }

    }

    /**
     * Filter by resolved status.
     *
     * @param  bool  $resolved
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function resolved($resolved)
    {
        if ($resolved) {
            return $this->where('status', SupportTicketStatus::RESOLVED->value);
        } else {
            return $this->where('status', '!=', SupportTicketStatus::RESOLVED->value);
        }
    }

    /**
     * Filter by rejected status.
     *
     * @param  bool  $rejected
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function rejected($rejected)
    {
        if ($rejected) {
            return $this->where('status', SupportTicketStatus::REJECTED->value);
        } else {
            return $this->where('status', '!=', SupportTicketStatus::REJECTED->value);
        }
    }

    /**
     * Filter by creation date range.
     *
     * @param  array  $range
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function createdRange($range)
    {
        if (empty($range) || ! is_array($range) || count($range) !== 2) {
            return $this;
        }

        $from = $range['from'] ?? null;
        $to = $range['to'] ?? null;

        if ($from && $to) {
            return $this->whereRaw('DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
        } elseif ($from) {
            return $this->whereRaw('DATE(created_at) >= ?', [$from]);
        } elseif ($to) {
            return $this->whereRaw('DATE(created_at) <= ?', [$to]);
        }

        return $this;
    }

    /**
     * Filter by reviewed date range.
     *
     * @param  array  $range
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function reviewedRange($range)
    {
        if (empty($range) || ! is_array($range) || count($range) !== 2) {
            return $this;
        }

        $from = $range['from'] ?? null;
        $to = $range['to'] ?? null;

        if ($from && $to) {
            return $this->whereRaw('DATE(reviewed_at) BETWEEN ? AND ?', [$from, $to]);
        } elseif ($from) {
            return $this->whereRaw('DATE(reviewed_at) >= ?', [$from]);
        } elseif ($to) {
            return $this->whereRaw('DATE(reviewed_at) <= ?', [$to]);
        }

        return $this;
    }
}
