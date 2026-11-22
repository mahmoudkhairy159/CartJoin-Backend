<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

final class SuspendedTenantAllowlist
{
    /** @var list<string> */
    private const ROUTE_NAMES = [
        'tenant-api.auth.login',
        'tenant-api.auth.logout',
        'tenant-api.auth.refresh-token',
        'tenant-api.auth.get-info',
        'tenant-api.forgot-password',
        'tenant-api.forgot-password.resend-otp-code',
        'tenant-api.reset',
        'tenant-api.verify',
        'tenant-api.tenants.show',
        'tenant-api.tenants.suspension-state',
        'tenant-api.subscription.show',
        'tenant-api.subscription.invoices',
        'tenant-api.subscription.invoice',
        'tenant-api.subscription.payment-session',
        'tenant-api.subscription.plans',
        'tenant-api.subscription.cancel',
        // Continue servicing existing transactions while new purchases remain unavailable.
        'tenant-api.orders.index',
        'tenant-api.orders.show',
        'tenant-api.orders.update-status',
        'tenant-api.orders.cancel',
        'tenant-api.payments.index',
        'tenant-api.payments.show',
        'tenant-api.payments.proof',
        'tenant-api.payments.approve',
        'tenant-api.payments.reject',
        'tenant-api.shipments.index',
        'tenant-api.shipments.store',
        'tenant-api.shipments.show',
        'tenant-api.shipments.update',
        'tenant-api.shipments.tracking',
        'tenant-api.shipments.events',
        'tenant-api.shipments.delivery-exceptions',
        'tenant-api.packing.state',
        'tenant-api.packing.events',
        'tenant-api.packing.retry-fulfillment',
        'tenant-api.packing.confirm-physical',
        'tenant-api.packing.save',
        'tenant-api.packing.seal',
        'tenant-api.packing.reopen',
        'tenant-api.packing.void-parcel',
        'tenant-api.refunds.index',
        'tenant-api.refunds.show',
        'tenant-api.refunds.preview',
        'tenant-api.refunds.store',
        'tenant-api.refunds.settle',
        'tenant-api.refunds.verify',
        'tenant-api.refunds.withdraw',
        'tenant-api.returns.index',
        'tenant-api.returns.show',
        'tenant-api.returns.approve',
        'tenant-api.returns.reject',
        'tenant-api.returns.mark-received',
        'tenant-api.returns.shipments.close-missing',
        'tenant-api.returns.cancel',
        'tenant-api.returns.restock',
        'tenant-api.returns.refund',
        'tenant-api.returns.reconcile-refund',
        'tenant-api.settlements.index',
        'tenant-api.settlements.show',
        'tenant-api.settlements.lines.index',
        'tenant-api.payouts.index',
        'tenant-api.payouts.show',
        'tenant-api.payouts.events',
    ];

    public function contains(?string $routeName): bool
    {
        return $routeName !== null && in_array($routeName, self::ROUTE_NAMES, true);
    }

    /** @return list<string> */
    public function routeNames(): array
    {
        return self::ROUTE_NAMES;
    }
}
