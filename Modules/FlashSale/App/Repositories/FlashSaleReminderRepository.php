<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleReminderRepositoryInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

final class FlashSaleReminderRepository implements FlashSaleReminderRepositoryInterface
{
    public function reminders(int $tenantId): Builder
    {
        return DB::table('flash_sale_reminders')->where('tenant_id', $tenantId);
    }

    public function reserveNotice(array $attributes): bool
    {
        return DB::table('flash_sale_staff_notices')->insertOrIgnore($attributes) === 1;
    }

    public function isAllocationExhausted(FlashSale $sale): bool
    {
        $options = DB::table('flash_sale_products as p')->where('p.tenant_id', $sale->tenant_id)
            ->where('p.flash_sale_id', $sale->id)->where('p.is_active', 1)->whereNull('p.archived_at');

        return (clone $options)->exists() && ! $options->where(function (Builder $option): void {
            $option->whereNull('p.stock_limit')->orWhereRaw('p.stock_limit > p.sold_count + COALESCE((SELECT SUM(a.quantity) FROM flash_sale_allocations a WHERE a.tenant_id = p.tenant_id AND a.flash_sale_product_id = p.id AND a.status IN (1, 2)), 0)');
        })->exists();
    }

    public function buyer(int $tenantId, int $userId): ?User
    {
        return User::query()->whereKey($userId)->where('is_guest', 0)->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->whereHas('tenantCustomers', fn ($link) => $link->where('tenant_id', $tenantId)
            ->where('is_active', 1)->where('blocked', 0))->first();
    }

    public function subscribers(int $tenantId, int $campaignId): Builder
    {
        return $this->reminders($tenantId)->where('flash_sale_id', $campaignId)->whereNull('sent_at');
    }

    public function eligibleStaff(int $tenantId, int $campaignId, int $kind): EloquentBuilder
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)->with('role')
            ->whereNotExists(fn ($notice) => $notice->selectRaw('1')->from('flash_sale_staff_notices as n')
                ->where('n.tenant_id', $tenantId)->where('n.flash_sale_id', $campaignId)->where('n.kind', $kind)
                ->whereColumn('n.tenant_admin_id', 'tenant_admins.id'));
    }
}
