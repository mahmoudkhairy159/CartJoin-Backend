<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class TenantContractFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            $q->where('code', 'like', "%{$search}%")
                ->orWhereHas('tenant', function ($tenantQuery) use ($search) {
                    $tenantQuery->whereHas('translations', function ($tq) use ($search) {
                        $tq->where('name', 'like', "%{$search}%");
                    })->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('supervisors', function ($supervisorQuery) use ($search) {
                    $supervisorQuery->where('name', 'like', "%{$search}%");
                });
        });
    }

    public function code($code)
    {
        return $this->where('code', 'like', "%{$code}%");
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function status($status)
    {
        $now = now()->toDateString();

        return (int) $status === 1
            ? $this->where('start_date', '<=', $now)->where('end_date', '>=', $now)
            : $this->where(function ($q) use ($now) {
                $q->whereNull('start_date')
                    ->orWhereNull('end_date')
                    ->orWhere('start_date', '>', $now)
                    ->orWhere('end_date', '<', $now);
            });
    }

    public function contractType($contractType)
    {
        if (is_string($contractType)) {
            $decoded = json_decode($contractType, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $contractType = $decoded;
            }
        }

        if (is_array($contractType)) {
            return $this->whereIn('contract_type', $contractType);
        }

        return $this->where('contract_type', $contractType);
    }

    public function startDate($date)
    {
        return $this->where('start_date', '>=', $date);
    }

    public function endDate($date)
    {
        return $this->where('end_date', '<=', $date);
    }

    public function transportationVehicleCapacity($capacity)
    {

        return $this->whereHas('transportationContractVehicleTypes', fn ($query) => $query->where('capacity', $capacity));
    }

    public function specialVehicleCapacity($capacity)
    {
        return $this->whereHas('specialContractVehicleTypes', fn ($query) => $query->where('capacity', $capacity));
    }

    public function dynamicVehicleCapacity($capacity)
    {
        return $this->whereHas('dynamicContractVehicleTypes', fn ($query) => $query->where('capacity', $capacity));
    }
}
