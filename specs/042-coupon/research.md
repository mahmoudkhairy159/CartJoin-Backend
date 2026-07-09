# Phase 0 Research: Coupon Module — Implementation

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each decision.

## Decision: `CouponPriceResolverInterface` owned by `Modules/Coupon`, not `Modules/Pricing`

- **Rationale**: The real `FlashSalePriceResolverInterface` (verified by direct file read) lives in `Modules/FlashSale/App/Contracts/`, the producer module — not in `Modules/Pricing`. Pricing's own spec (036) stated the opposite as a resolved Clarification, citing FlashSale as precedent, but that citation was factually incorrect. Following the *actual* precedent (owning module owns the contract) keeps Pricing decoupled from every discount-producing module's internals, matching Module-First Architecture.
- **Alternatives considered**: Follow Pricing spec 036's stated (but wrong) decision and put the interface in Pricing (rejected — would perpetuate the exact anti-pattern Pricing's own audit flagged as a violation, and contradicts the one working example in the codebase).

## Decision: Resolver performs full eligibility validation in one call

- **Rationale**: `Pricing\CouponStage` today has no per-user/product/category checks at all — Pricing's stage was never built to do multi-condition eligibility logic, and shouldn't be, since that's business logic that belongs to the module that owns the coupon's rules. A single `resolve()` call returning a complete verdict (per Clarifications, with a specific reason code) keeps Pricing's stage a thin consumer.
- **Alternatives considered**: Split into several interface methods (`isActive()`, `checkUsageLimit()`, etc.) that Pricing orchestrates (rejected — pushes business-rule sequencing into Pricing, the wrong module, and multiplies round-trips).

## Decision: Stackable coupons sum their discounts

- **Rationale**: Per Clarifications, `is_stackable` being a per-coupon flag only makes sense as "can combine with other stackable discounts," not as a tie-breaker — summing (capped by each coupon's own limits and the overall cart subtotal) is the only interpretation consistent with the flag's name and the documented "stacking rules with FlashSale/Promotion" language.
- **Alternatives considered**: Apply only the larger discount (rejected per Clarifications — makes the stackable flag meaningless).

## Decision: No vendor-scoping schema groundwork

- **Rationale**: Per Clarifications, adding a speculative `vendor_id` column for an explicitly Phase-2, undesigned feature risks guessing wrong (single-vendor vs. many-to-many, dual-scope-like Vendor's own careful design in spec 030). YAGNI applies.
- **Alternatives considered**: Add a nullable `vendor_id` now "just in case" (rejected per Clarifications).

## Decision: `is_stackable` and (if needed) `coupon_redemptions.status` added via new migrations

- **Rationale**: `is_stackable` is a confirmed live schema-drift bug (Pricing already reads a column that doesn't exist) — this spec, as the owning module, must add it. `coupon_redemptions.status` is needed for REQ-042-004's lifecycle; the actual migration must be checked during Phase 1 to confirm whether it's missing or already present before writing a redundant migration.
- **Alternatives considered**: None — these are directly required by already-committed requirements.

## Confirmed non-issues / already-correct groundwork

- **Models, translations, filters** — `Coupon`, `CouponTranslation`, `CouponProduct`, `CouponCategory`, `CouponRedemption` models already exist with correct relations and traits; no rework needed, only a Service/Repository layer added on top.
- **Per-tenant code uniqueness** — already the documented and expected design (`UNIQUE(tenant_id, code)`), consistent with every other tenant-scoped unique-identifier rule in the codebase (slugs, SKUs).
