<?php

declare(strict_types=1);

namespace Modules\Tax\App\Contracts;

/**
 * The narrow contract price-computing consumers use to resolve a tenant's
 * tax rate (today: Modules\Pricing's TaxStage).
 *
 * Owned by Tax, the module that owns the rate rows — mirroring
 * Modules\Coupon\App\Contracts\CouponPriceResolverInterface. Consumers
 * depend on this interface instead of importing Tax's Eloquent model, so
 * Tax can change its schema without breaking them (constitution Principle
 * II — producer owns cross-module interfaces).
 *
 * Only scalars cross the boundary: the contract must not reference
 * Pricing's PriceContext/Money, which would invert the dependency
 * direction. The rate is returned as a decimal string (matching
 * `Tax.rate`'s `decimal:4` cast) for bcmath-safe math in the consumer;
 * `null` means "no active tax row for this tenant" (zero-rated).
 *
 * Scope: general per-tenant rate only. A tax-class parameter is
 * intentionally OMITTED (research.md R4) — no `TaxClass` entity exists
 * today, and a parameter that looks functional but does nothing is a
 * foot-gun, not forward-compatibility. When a real tax-class feature is
 * built, the interface gains the parameter alongside the schema that
 * makes it meaningful.
 */
interface TaxResolverInterface
{
    /**
     * Resolve the active general tax rate for a tenant, or null if none.
     *
     * Selection logic is the "most recent active row" tie-break the
     * consumer (TaxStage) historically relied on:
     *   where('tenant_id', $tenantId)->where('is_active', true)
     *     ->orderByDesc('id')->first()
     */
    public function resolveRate(int $tenantId): ?string;
}
