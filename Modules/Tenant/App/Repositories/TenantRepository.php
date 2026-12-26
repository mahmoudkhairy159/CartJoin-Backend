<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;

class TenantRepository extends CustomBaseRepository implements TenantRepositoryInterface
{
    public function requireTenant(int $id): Tenant
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    public function model(): string
    {
        return Tenant::class;
    }

    public function existsById(int $id): bool
    {
        return $this->model->newQuery()->where('id', $id)->exists();
    }

    public function lifecycleTenant(int $tenantId, bool $lock = false): Tenant
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function findByProvisioningKey(string $key): ?Tenant
    {
        return Tenant::withoutActiveScope()->useWritePdo()->where('provisioning_key', $key)->first();
    }

    public function provisioningConflicts(array $data): array
    {
        return filled($data['code'] ?? null) && Tenant::withoutActiveScope()->useWritePdo()
            ->whereRaw('LOWER(code) = ?', [strtolower($data['code'])])->exists() ? ['code'] : [];
    }

    public function retainedData(int $tenantId): array
    {
        $tables = [
            'orders', 'order_drafts', 'invoices', 'credit_notes', 'shipments', 'payments', 'payment_intents',
            'payment_events', 'refunds', 'return_requests', 'settlements', 'settlement_finance_exceptions',
            'payouts', 'payout_reconciliation_imports', 'payout_return_postings', 'settlement_payment_evidence',
            'wallet_accounts', 'wallet_ledger_entries', 'wallet_holds', 'subscription_invoices',
            'subscription_payment_events', 'gift_cards', 'gift_card_transactions', 'gift_card_purchases', 'gift_card_reservations',
            'inventory_locations', 'inventory_movements', 'inventory_reservations', 'inventory_adjustments', 'inventory_transfer_requests',
        ];

        return array_values(array_filter($tables, static fn (string $table): bool => Schema::hasColumn($table, 'tenant_id') && DB::table($table)->where('tenant_id', $tenantId)->exists()));
    }

    public function revokeTenantStaffSessions(int $tenantId): void
    {
        DB::table('tenant_admins')->where('tenant_id', $tenantId)->increment('token_version');
    }

    public function isActiveOwner(int $tenantId, int $ownerId): bool
    {
        return DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('id', $ownerId)
            ->where('is_owner', 1)->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')->exists();
    }

    public function deleteEmptyTenant(Tenant $tenant): void
    {
        $image = $tenant->image;
        if (! $tenant->delete()) {
            throw new \RuntimeException('Tenant deletion was rejected.');
        }

        if ($image) {
            DB::afterCommit(fn () => $this->deleteFile($image));
        }
    }

    public function findByCode(string $code): ?Tenant
    {
        return $this->model
            ->where('code', $code)
            ->first();
    }

    public function getTenantsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function saveLifecycle(Tenant $tenant, array $changes): void
    {
        if (! $tenant->exists || ! $tenant->forceFill($changes)->save()) {
            throw new \RuntimeException('Tenant lifecycle update was rejected.');
        }
    }
}
