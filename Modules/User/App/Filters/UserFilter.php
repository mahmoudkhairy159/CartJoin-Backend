<?php

namespace Modules\User\App\Filters;

use EloquentFilter\ModelFilter;

class UserFilter extends ModelFilter
{
    /**
     * Search across multiple fields
     */
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereLike('email', "%$search%")
                ->orWhereLike('name', "%$search%")
                ->orWhereLike('username', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereLike('address', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereTranslationLike('slug', "%$search%")
                        ->orWhereLike('code', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                });
        });
    }

    /**
     * Filter by status (active/inactive)
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by blocked status
     */
    public function blocked($blocked)
    {
        return $this->where('blocked', $blocked);
    }

    /**
     * Filter by tenant ID
     */
    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function tenantContractId($id)
    {
        return $this->where('tenant_contract_id', $id);
    }

    /**
     * Filter by verification status
     */
    public function verified($verified)
    {
        if ($verified) {
            return $this->whereNotNull('verified_at');
        }

        return $this->whereNull('verified_at');
    }

    /**
     * Filter by creation date range
     */
    public function createdBetween($dates)
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }

    /**
     * Filter by created by admin
     */
    public function createdBy($adminId)
    {
        return $this->where('created_by', $adminId);
    }

    /**
     * Filter by updated by admin
     */
    public function updatedBy($adminId)
    {
        return $this->where('updated_by', $adminId);
    }

    /**
     * Filter by type
     */
    public function type($type)
    {
        return $this->where('type', $type);
    }

    /**
     * Filter by address
     */
    public function address($address)
    {
        return $this->where(function ($q) use ($address) {
            $q->whereLike('address', "%$address%")
                ->orWhereLike('address_latitude', "%$address%")
                ->orWhereLike('address_longitude', "%$address%");
        });
    }

    /**
     * Filter by parent user ID
     */
    public function parentId($parentId)
    {
        return $this->whereHas('parents', function ($q) use ($parentId) {
            $q->where('users.id', $parentId);
        });
    }

    /**
     * Filter by child user ID
     */
    public function childId($childId)
    {
        return $this->whereHas('children', function ($q) use ($childId) {
            $q->where('users.id', $childId);
        });
    }

    /**
     * Filter by allowed to send special trip requests
     */
    public function allowedToSendSpecialTripRequests($allowedToSendSpecialTripRequests)
    {
        return $this->where('allowed_to_send_special_trip_requests', $allowedToSendSpecialTripRequests);
    }

    /**
     * Filter by allowed to send dynamic trip requests
     */
    public function allowedToSendDynamicTripRequests($allowedToSendDynamicTripRequests)
    {
        return $this->where('allowed_to_send_dynamic_trip_requests', $allowedToSendDynamicTripRequests);
    }

    /**
     * Exclude users who are already passengers on a given route shift.
     */
    public function excludeRouteShiftPassengers($routeShiftId)
    {
        if (! $routeShiftId) {
            return $this;
        }

        return $this->whereDoesntHave('routeShifts', function ($q) use ($routeShiftId) {
            $q->where('route_shifts.id', $routeShiftId);
        });
    }

    /**
     * Exclude users who are already passengers on a given trip.
     */
    public function excludeTripPassengers($tripId)
    {
        if (! $tripId) {
            return $this;
        }

        return $this->whereDoesntHave('trips', function ($q) use ($tripId) {
            $q->where('trips.id', $tripId);
        });
    }

    public function deletedByUser($value = true)
    {
        return $this->where(function ($q) use ($value) {
            return $q->when($value, function ($q) {
                return $q->whereNotNull('deleted_by_user_at');
            })->when(! $value, function ($q) {
                return $q->whereNull('deleted_by_user_at');
            });
        });
    }
}
