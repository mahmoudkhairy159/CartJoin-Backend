<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Modules\PriceList\App\DTOs\ContractBuyer;

interface ContractCatalogRepositoryInterface
{
    public function member(int $tenantId, int $buyerId): ?object;

    public function channelId(int $tenantId, ?int $previewId, string $host): ?int;

    public function browsing(EloquentBuilder $products, ?int $tenant, ContractBuyer $buyer): EloquentBuilder;

    public function productRule(int $tenantId, int $productId): ?object;

    public function hasRules(int $tenantId): bool;

    public function overview(int $tenantId): array;

    public function lockTenant(int $tenantId): bool;

    public function removeMember(int $tenantId, int $userId): int;

    public function removeRule(int $tenantId, int $productId): int;

    public function hasCompany(int $tenantId, int $companyId): bool;

    public function location(int $tenantId, int $locationId): ?object;

    public function hasChannel(int $tenantId, int $channelId): bool;

    public function hasCustomer(int $tenantId, int $userId): bool;

    public function hasProduct(int $tenantId, int $productId): bool;

    public function storeCompany(int $tenantId, string $name): array;

    public function storeChannel(int $tenantId, string $host, string $name): array;

    public function storeLocation(int $tenantId, int $companyId, string $name): array;

    public function storeMember(int $tenantId, int $userId, int $locationId, DateTimeInterface $now): void;

    public function storeRule(int $tenantId, int $productId, array $target, DateTimeInterface $now): void;
}
