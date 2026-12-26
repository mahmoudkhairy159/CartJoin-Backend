<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Contracts;

interface DashboardRepositoryInterface
{
    public function tenantMetrics(int $tenantId, string $period): array;

    public function tenantSummary(int $tenantId, string $period): array;

    public function vendorMetrics(int $tenantId, int $vendorId, string $period): array;

    public function platformMetrics(string $period, ?int $tenantId = null): array;

    public function vendorSalesTrend(int $tenantId, int $vendorId, string $period): array;

    public function vendorOrdersByStatus(int $tenantId, int $vendorId, string $period): array;

    public function vendorTopProducts(int $tenantId, int $vendorId, string $period): array;

    public function vendorRecentOrders(int $tenantId, int $vendorId, string $period): array;

    public function vendorLowStockItems(int $tenantId, int $vendorId, string $period): array;

    public function platformOrdersTrend(string $period, ?int $tenantId = null): array;

    public function platformOrdersByStatus(string $period, ?int $tenantId = null): array;

    public function platformPaymentsByStatus(string $period, ?int $tenantId = null): array;

    public function platformTopTenants(string $period, ?int $tenantId = null): array;

    public function platformTopVendors(string $period, ?int $tenantId = null): array;

    public function platformRecentOrders(string $period, ?int $tenantId = null): array;

    public function platformCatalog(string $period, ?int $tenantId = null): array;

    public function platformCustomers(string $period, ?int $tenantId = null): array;
}
