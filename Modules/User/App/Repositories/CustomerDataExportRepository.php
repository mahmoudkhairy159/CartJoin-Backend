<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\User\App\Contracts\CustomerDataExportRepositoryInterface;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Models\UserExportJob;

final class CustomerDataExportRepository extends CustomBaseRepository implements CustomerDataExportRepositoryInterface
{
    private const SECTIONS = [
        'addresses' => ['user_addresses', ['id', 'tenant_id', 'type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code']],
        'store_relationships' => ['tenant_customers', ['id', 'tenant_id', 'default_shipping_address_id', 'default_billing_address_id', 'created_at']],
        'orders' => ['orders', ['id', 'tenant_id', 'order_number', 'currency_id', 'grand_total', 'status', 'placed_at']],
        'wallet_accounts' => ['wallet_accounts', ['id', 'tenant_id', 'currency_id', 'balance', 'held_balance', 'status']],
        'loyalty_accounts' => ['loyalty_accounts', ['id', 'tenant_id', 'loyalty_program_id', 'points_balance', 'reserved_points']],
        'reviews' => ['reviews', ['id', 'tenant_id', 'product_id', 'rating', 'title', 'body', 'status', 'created_at']],
        'consents' => ['customer_marketing_consents', ['id', 'tenant_id', 'purpose', 'channel', 'granted', 'notice_version', 'updated_at']],
    ];

    public function model(): string
    {
        return UserExportJob::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function forCustomer(int $userId): Builder
    {
        return $this->query()->where('requester_id', $userId);
    }

    public function forJob(string $publicId): Builder
    {
        return $this->query()->where('public_id', $publicId);
    }

    public function sections(int $userId): iterable
    {
        foreach (self::SECTIONS as $key => [$table, $columns]) {
            yield $key => DB::table($table)->where('user_id', $userId)->select($columns)->lazyById(200);
        }
        yield 'group_memberships' => DB::table('user_group_members as member')
            ->join('user_groups as groups', 'groups.id', '=', 'member.user_group_id')
            ->join('tenant_customers as relationship', fn ($join) => $join
                ->on('relationship.id', '=', 'member.tenant_customer_id')->on('relationship.user_id', '=', 'member.user_id')
                ->on('relationship.tenant_id', '=', 'groups.tenant_id'))
            ->where('member.user_id', $userId)
            ->select('member.user_group_id', 'groups.tenant_id')
            ->lazyById(200, 'member.user_group_id', 'user_group_id');
    }

    private function query(): Builder
    {
        return UserExportJob::query()->where('requester_guard', 'user-api')->whereNull('tenant_id')
            ->where('type', UserExportJobType::CUSTOMER_PORTABILITY->value);
    }

    public function persistRequest(UserExportJob $job): void
    {
        if ($job->exists || $job->requester_id < 1 || ! $job->save()) {
            throw new \RuntimeException('Unable to persist the customer export request.');
        }
    }

    public function staffJob(string $publicId, string $guard, ?int $requesterId, ?int $tenantId): ?UserExportJob
    {
        if ($requesterId < 1 || ! in_array($guard, ['admin-api', 'tenant-api'], true)
            || ($guard === 'tenant-api' && $tenantId < 1)) {
            return null;
        }

        return UserExportJob::query()->where('public_id', $publicId)
            ->where('requester_guard', $guard)->where('requester_id', $requesterId)
            ->whereIn('type', [UserExportJobType::EXPORT->value, UserExportJobType::IMPORT_PREVIEW->value])
            ->when($guard === 'tenant-api', fn ($query) => $query->where('tenant_id', $tenantId))
            ->first();
    }
}
