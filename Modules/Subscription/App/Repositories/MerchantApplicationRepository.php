<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Models\MerchantApplication;
use Prettus\Repository\Eloquent\BaseRepository;

final class MerchantApplicationRepository extends BaseRepository
{
    public function model(): string
    {
        return MerchantApplication::class;
    }

    public function byKey(string $key): ?MerchantApplication
    {
        return $this->model->newQuery()->useWritePdo()->where('idempotency_key', $key)->first();
    }

    public function createApplication(array $data): MerchantApplication
    {
        return $this->model->create($data);
    }

    public function lookupStatus(string $reference, string $phone): int
    {
        return $this->model->newQuery()->where('reference', $reference)->where('phone', $phone)
            ->firstOrFail(['status'])->status->value;
    }

    public function applications(?int $status = null, int $perPage = 20)
    {
        return $this->model->newQuery()->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate($perPage);
    }

    public function lock(int $id): MerchantApplication
    {
        return $this->model->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function readiness(int $tenantId): array
    {
        if (! DB::table('tenants')->where('id', $tenantId)->exists()) {
            throw new ModelNotFoundException;
        }
        $settings = DB::table('tenant_settings')->where('tenant_id', $tenantId)->first();

        return [
            'business_profile' => DB::table('tenant_translations')->where('tenant_id', $tenantId)->whereNotNull('name')->exists(),
            'owner_access' => DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('is_owner', 1)->where('is_active', 1)->whereNotNull('last_login_at')->exists(),
            'currency' => (bool) $settings?->currency_id,
            'shipping_origin' => (bool) $settings?->shipping_origin_country_id,
            'payment_method' => DB::table('payment_gateways')->where('tenant_id', $tenantId)->where('is_active', 1)->exists(),
            'published_catalog' => Product::query()->where('products.tenant_id', $tenantId)->published()->exists(),
        ];
    }
}
