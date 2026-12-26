<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelReadInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;

final readonly class ShoppingFunnelReadService implements ShoppingFunnelReadInterface
{
    public function __construct(private ShoppingMeasurementRepositoryInterface $repo, private TenantContextInterface $tenant) {}

    private function scope(?int $tenantId, ?int $vendorId): void
    {
        abort_unless(($tenantId === null && $vendorId === null) || ($tenantId !== null && $this->tenant->id() === $tenantId), 404);
        if ($vendorId !== null) {
            abort_unless($this->repo->vendorApproved($tenantId, $vendorId), 404);
        }
    }

    public function coverage(?int $tenantId, ?int $vendorId, CarbonInterface $asOf): array
    {
        $this->scope($tenantId, $vendorId);

        return $this->repo->coverage($tenantId, $vendorId, CarbonImmutable::instance($asOf)->utc());
    }

    public function chunk(?int $tenantId, ?int $vendorId, string $fromDay, string $toDay, CarbonInterface $asOf, int $afterId, int $limit = 200): array
    {
        $this->scope($tenantId, $vendorId);

        return $this->repo->batch($tenantId, $vendorId, $fromDay, $toDay, CarbonImmutable::instance($asOf)->utc(), max(0, $afterId), max(1, min(200, $limit)));
    }
}
