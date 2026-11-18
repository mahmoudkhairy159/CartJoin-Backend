# Versioned paid item basis

## Contract and purpose

`Modules\Order\App\Contracts\PaidOrderItemBasisInterface::forOrder(tenantId, orderId)` returns `PaidOrderBasisData` with `schemaVersion`, item DTOs and paid shipping / shipping-funded loyalty. Each item exposes decimal strings `lineGross`, `couponDiscount`, `loyaltyDiscount`, `paidGross`, `taxAmount`, `lineDiscount`, plus purchased quantity and order-item ID. The module-owned repository explicitly predicates tenant ID and uses the classified Order scope. Consumers use this port rather than deriving a new money formula from another module's model.

Version 2 is written only by the updated Invoice checkout producer. Frozen unit price, unit discount, per-unit tax and quantities reconstruct the checkout formula; coupon cents are allocated with per-line caps; loyalty reduces goods first, with any excess separately allocated to shipping. Goods paid plus shipping paid must equal order grand total. Wallet and gift cards remain paid tenders; only the external gateway remainder is reduced by them. The service validates subtotal, tax, total discounts and payable totals and fails closed on inconsistent canonical snapshots. Existing consumed Loyalty allocations are respected only when their goods totals and caps reconcile. A historical allocation that funds more than the goods basis requires operator review; the service never rewrites point lots or fabricates shipping restoration.

The additive nullable `orders.pricing_snapshot_version` migration intentionally does not backfill old rows. Null or 1 preserves the explicit legacy Refund contract: stored `line_total` is treated as the tax-inclusive paid line. Old snapshots have inconsistent provenance, so their intent cannot safely be inferred from current products or recalculated with today's prices. Unsupported versions fail closed.

## Refund contract

Refund's preview and initiate use `paidGross - already refunded money` for the item ceiling, retaining the independent order/payment headroom checks. A positive `quantity` caps money to the corresponding paid units. On a canonical 100.00 two-unit line funded with 20.00 loyalty and 80.00 money, one unit exposes at most 40.00 money; it cannot release 50.00 plus restored loyalty. Split payment legs partition the allowed units once.

Explicit `quantity: 0` identifies a monetary adjustment and writes zero physical units. It does not imply a return or restore unit-based loyalty. Omitted quantity keeps the existing all-remaining-units contract. A duplicate item mixing monetary-only and unit-based intent fails closed; HTTP requests already reject all duplicate line IDs. Negative quantities fail validation. Positive monetary amounts remain required, so a zero-money physical return must use its own return workflow; it cannot be represented as a zero-value refund.

Preview is still read-only. Pending/manual/succeeded payment reservations and idempotency rules remain in Refund. No provider is activated and no migration resets existing data.

## Verification

`CanonicalPaidItemBasisTest` covers paid-unit caps, persisted unit attribution vs monetary-only adjustments, exact coupon cents, multiple payment rails, wallet/gift-card treatment, shipping loyalty residual, incompatible actual allocations and explicit legacy/corrupt-snapshot handling. The CheckoutService producer test creates real taxable/line-discounted order snapshots through checkout, verifies marker 2 and canonical gross/tax/discount fields, and checks Refund preview can return the actual 104.00 paid amount when raw persisted `line_total` is only 90.00.
