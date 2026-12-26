<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Contracts\TenantBranchRepositoryInterface;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Models\TenantBranchExportJob;

class TenantBranchRepository extends CustomBaseRepository implements TenantBranchRepositoryInterface
{
    /**
     * {@inheritdoc}
     */
    public function model(): string
    {
        return TenantBranch::class;
    }

    /**
     * Branches have no file uploads today — opt out of the base's
     * automatic file resolution on create/update/delete.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Tenant-scoped query builder for branches.
     *
     * Explicit tenant WHERE is required because there is no global tenant
     * scope yet (see Feature 001). Returns an unexecuted Builder so the
     * service can paginate.
     */
    public function getByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);
        $this->restrictStaffBranches($query, $tenantId);

        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Branch row count for export estimation.
     */
    public function getTenantBranchesCountForExport(array $filters = []): int
    {
        if (! empty($filters)) {
            return $this->model->filter($filters)->count();
        }

        return $this->model->newQuery()->count();
    }

    /**
     * Find a single branch scoped to a tenant, with optional relations.
     *
     * Returns null when the branch does not exist or belongs to a different
     * tenant — callers report this as 404 to preserve tenant isolation.
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [], ?TenantBranchStatus $status = null): ?TenantBranch
    {
        $query = $this->model->where('tenant_id', $tenantId)->where('id', $id);
        $this->restrictStaffBranches($query, $tenantId);
        if ($status !== null) {
            $query->where('status', $status->value);
        }
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }

    private function restrictStaffBranches(Builder $query, int $tenantId): void
    {
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);
        if ($branches !== null) {
            $query->whereIn('tenant_branches.id', $branches);
        }
    }

    public function lifecycleBranch(int $id, ?int $tenantId, bool $lock = false): TenantBranch
    {
        $query = $this->model->newQuery()->whereKey($id)
            ->when($tenantId !== null, fn (Builder $branches) => $branches->where('tenant_id', $tenantId));

        if ($lock) {
            $owner = $tenantId ?? (int) $query->firstOrFail(['tenant_id'])->tenant_id;
            $this->lockTenant($owner);
            $query->where('tenant_id', $owner)->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    public function lockTenant(int $tenantId): void
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    public function assertNamesAvailable(int $tenantId, array $translations, ?int $excludingId = null): void
    {
        foreach ($translations as $locale => $translation) {
            $name = $translation['name'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }
            $existing = DB::table('tenant_branch_translations as translation')
                ->join('tenant_branches as branch', 'branch.id', '=', 'translation.tenant_branch_id')
                ->where('branch.tenant_id', $tenantId)->where('translation.locale', $locale)->where('translation.name', $name)
                ->when($excludingId !== null, fn ($query) => $query->where('branch.id', '<>', $excludingId))
                ->lockForUpdate()->first(['branch.id']);
            if ($existing !== null) {
                throw ValidationException::withMessages([$locale.'.name' => __('tenant::app.admin.tenant_branches.validation.name-already-exists', ['name' => $name])]);
            }
        }
    }

    public function clearDefaultBranch(int $tenantId, int $branchId): void
    {
        $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('default_for_tenant_id', $tenantId)->whereKeyNot($branchId)
            ->update(['default_for_tenant_id' => null]);
    }

    public function dependencies(TenantBranch $branch): array
    {
        $tenantId = (int) $branch->tenant_id;
        $locations = DB::table('inventory_locations')->where('tenant_id', $tenantId)
            ->where('tenant_branch_id', $branch->id)->select('id');
        $hasInventory = Schema::hasTable('inventory_locations');
        $hasOrderAttribution = Schema::hasColumn('orders', 'tenant_branch_id');
        $hasReservations = $hasInventory && Schema::hasTable('inventory_reservations');
        $orderScope = DB::table('orders')->where('orders.tenant_id', $tenantId)->where(function ($orders) use ($branch, $hasReservations, $locations, $tenantId): void {
            $orders->where('orders.tenant_branch_id', $branch->id);
            if ($hasReservations) {
                $orders->orWhere(fn ($legacy) => $legacy->whereNull('orders.tenant_branch_id')->whereExists(
                    fn ($reservations) => $reservations->selectRaw('1')->from('inventory_reservations')
                        ->where('tenant_id', $tenantId)->where('referenceable_type', (new Order)->getMorphClass())
                        ->whereColumn('referenceable_id', 'orders.id')->whereIn('location_id', clone $locations),
                ));
            }
        });
        $openOrders = [OrderStatusCode::PENDING->value, OrderStatusCode::CONFIRMED->value,
            OrderStatusCode::PROCESSING->value, OrderStatusCode::SHIPPED->value, OrderStatusCode::REFUND_REQUESTED->value];

        return [
            'default_branch' => $branch->default_for_tenant_id === $tenantId,
            'inventory_locations' => $hasInventory ? (clone $locations)->count() : 0,
            'stock_balances' => $hasInventory && Schema::hasTable('inventory_balances') ? DB::table('inventory_balances')->where('tenant_id', $tenantId)
                ->whereIn('location_id', clone $locations)->where(fn ($stock) => $stock->where('on_hand', '>', 0)->orWhere('reserved', '>', 0))->count() : 0,
            'active_reservations' => $hasReservations ? DB::table('inventory_reservations')->where('tenant_id', $tenantId)
                ->whereIn('location_id', clone $locations)->where('status', InventoryReservationStatus::ACTIVE->value)->count() : 0,
            'order_history' => $hasOrderAttribution ? (clone $orderScope)->count() : 0,
            'open_orders' => $hasOrderAttribution ? $orderScope->whereIn('status', $openOrders)->count() : 0,
        ];
    }

    public function forPlatformExport(string $publicId): Builder
    {
        // The worker has no authenticated request. Only the claimed job can
        // supply filters, and the originating administrator must still have access.
        $job = TenantBranchExportJob::query()->where('public_id', $publicId)
            ->where('type', TenantBranchExportJobType::EXPORT)
            ->where('status', TenantBranchExportJobStatus::PROCESSING)->firstOrFail();
        $actor = Admin::query()->with('role')->find($job->requester_id);
        if (! $actor || ! $actor->is_active || $actor->blocked || ! $actor->hasPermission('tenant-branches.export')) {
            throw new AuthorizationException;
        }

        return $this->model->newQuery()->filter($job->filters_snapshot ?? [])
            ->with(['tenant.translations', 'translations', 'address.translations'])
            ->orderByDesc('id');
    }

    public function storeAddress(TenantBranch $branch, array $values): void
    {
        $address = $branch->address()->where('tenant_id', $branch->tenant_id)
            ->lockForUpdate()->firstOrNew(['branch_id' => $branch->id]);
        $address->fill(['tenant_id' => $branch->tenant_id, 'branch_id' => $branch->id] + $values);
        if (! $address->save()) {
            throw new \RuntimeException('Branch address was not persisted.');
        }
    }

    public function saveTransition(TenantBranch $branch): void
    {
        if (! $branch->save()) {
            throw new \RuntimeException('Branch transition was not persisted.');
        }
    }

    public function deleteBranch(TenantBranch $branch): bool
    {
        return (bool) $branch->delete();
    }
}
