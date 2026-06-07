<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;

class AdminTenantContractAccessService
{
    public function currentAdmin(): ?Admin
    {
        /** @var Admin|null */
        return Auth::guard('admin-api')->user();
    }

    public function canControlAnyContract(): bool
    {
        $admin = $this->currentAdmin();

        if (! $admin) {
            return true; // Non-admin contexts are unrestricted
        }

        return (bool) optional($admin->role)->can_control_any_contract;
    }

    /**
     * @return array<int>
     */
    public function supervisedContractIds(): array
    {

        $admin = $this->currentAdmin();

        if (! $admin) {
            return [];
        }

        return $admin->supervisedContracts()
            ->getQuery()->getModel()::withoutAdminTenantContractScope()
            ->whereIn('id', function ($query) use ($admin) {
                $query->select('tenant_contract_id')
                    ->from('tenant_contract_supervisors')
                    ->where('admin_id', $admin->id);
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessContractId(?int $tenantContractId): bool
    {
        if ($this->canControlAnyContract()) {
            return true;
        }

        if ($tenantContractId === null) {
            return false;
        }

        return in_array($tenantContractId, $this->supervisedContractIds(), true);
    }

    /**
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    public function assertCanAccessContractId(?int $tenantContractId): void
    {
        if (! $this->canAccessContractId($tenantContractId)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => __('app.unauthorized'),
                'statusCode' => 403,
            ], 403));
        }
    }

    /**
     * Scope a query to only return rows belonging to supervised contracts.
     *
     * @param  string  $qualifiedTenantContractColumn  e.g. "trips.tenant_contract_id"
     */
    public function scopeQueryToSupervisedContracts(Builder $builder, string $qualifiedTenantContractColumn): void
    {
        $contractIds = $this->supervisedContractIds();

        $builder->whereExists(function ($query) use ($qualifiedTenantContractColumn, $contractIds) {
            $query->selectRaw('1')
                ->from('tenant_contract_supervisors')
                ->whereColumn('tenant_contract_supervisors.tenant_contract_id', $qualifiedTenantContractColumn)
                ->whereIn('tenant_contract_supervisors.tenant_contract_id', $contractIds);
        });
    }
}
