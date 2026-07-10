# Implementation Plan: ShippingProvider Module — Compliance Audit

**Branch**: `048-shipping-provider-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/048-shipping-provider-audit/spec.md`

## Summary

ShippingProvider is a substantially-built module (contrary to its stale
"Scaffolded" doc banner) with correct encrypted credentials and a
textbook-correct signed-webhook trust boundary. Two real gaps: the
documented Vendor Admin label-purchase capability doesn't exist at all
(`vendor-api.php` is empty), and label creation never calls the carrier
adapter — it just persists whatever the client submits. This plan adds a new
Vendor surface (gated by an opt-in `vendor_label_purchase_enabled` setting
per Clarifications), wires label creation through `CarrierInterface` with a
manual fallback, and closes the strict-types/test-coverage gaps.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository` — no new dependency. Reuses `Modules\ShippingProvider\App\Contracts\CarrierInterface` (already exists) and `Modules\Shipping\App\Services\ShipmentService::ensureVendorOwnsOrderItems()`/`ensureVendorApproved()` (from `047-shipping-audit`).

**Storage**: MySQL/MariaDB. **New migration required**: add `vendor_label_purchase_enabled` (boolean, default `false`) to `tenant_shipping_providers`.

**Testing**: PHPUnit feature tests under `Modules/ShippingProvider/tests/Feature`, to be registered in `phpunit.xml` (confirmed absent).

**Target Platform**: Existing Laravel API, new Vendor guard surface (`auth:vendor-api`) plus the already-correct Admin/Tenant/User/Webhook surfaces.

**Performance Goals**: None targeted beyond ensuring the carrier-adapter call in REQ-048-002 has a bounded timeout so a slow/hung carrier doesn't block the request indefinitely — falls back to manual entry on timeout, per the doc's outage-fallback rule.

**Constraints**: Zero behavior regression to the already-correct Admin/Tenant/User/Webhook flows; manual label entry must keep working exactly as today when no carrier is enabled or the adapter call fails.

**Scale/Scope**: One new migration, one new Vendor controller/route set/request, one service-layer change to `ShipmentLabelService`, 3 strict-types additions.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-048-001's new Vendor surface reuses `047-shipping-audit`'s already-fixed dual-scoping pattern (tenant context via the corrected `ResolvesTenantContext`, vendor ownership, `tenant_vendors.approved`) rather than introducing a third, divergent implementation.
- **Principle II (Module-First Architecture)** — PASS; `Controller → ServiceInterface → Service → Repository → Model` maintained for the new Vendor controller; `CarrierInterface` (already the module's own contract) is the integration point for REQ-048-002, no new cross-module coupling.
- **Principle III (Convention Over Invention)** — REQ-048-001 reuses Shipping's own Vendor-scoping helpers rather than reinventing them; REQ-048-002's adapter-first-manual-fallback shape mirrors Cart's `FeatureUnavailableException` lazy-port pattern.
- **Principle IV (Layered Guards and RBAC)** — New Vendor routes require `auth:vendor-api` + a new `vendorPermission:vendor.shipping-labels.create`-class key in `config/vendor_acl.php` (currently absent — must be added).
- **Principle V (Migration Discipline)** — The new `vendor_label_purchase_enabled` migration is additive, defaults to `false` (per Clarifications, no silent capability grant on deploy), with a correct `down()`.
- **Principle VI (API Surface Consistency)** — New routes follow `api/vendor/v1/shipments/{shipmentId}/labels`, route names `vendor-api.shipping-labels.*`.
- **Principle VII (Observability and Testability)** — Both requirements get feature-test coverage; this plan adds the first tests for the module.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/048-shipping-provider-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/ShippingProvider/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_add_vendor_label_purchase_enabled_to_tenant_shipping_providers_table.php   # NEW — REQ-048-001
├── App/
│   ├── Http/
│   │   ├── Controllers/Vendor/ShipmentLabelController.php   # NEW — REQ-048-001
│   │   └── Requests/Vendor/ShipmentLabel/StoreVendorShipmentLabelRequest.php   # NEW
│   ├── Services/
│   │   └── ShipmentLabelService.php   # MODIFIED — createForShipment() calls CarrierInterface first, falls back to manual (REQ-048-002); new createForVendor() with dual-scoping + policy-flag check (REQ-048-001)
│   ├── resources/Vendor/ShipmentLabel/{ShipmentLabelResource,ShipmentLabelCollection}.php   # NEW
│   └── Providers/
│       ├── ShippingProviderServiceProvider.php   # MODIFIED — add declare(strict_types=1); (REQ-048-003)
│       ├── RouteServiceProvider.php              # MODIFIED — add declare(strict_types=1); (REQ-048-003)
│       └── EventServiceProvider.php              # MODIFIED — add declare(strict_types=1); (REQ-048-003)
├── config/
│   └── vendor_acl.php   # NEW — REQ-048-001
├── routes/
│   └── vendor-api.php   # MODIFIED — real routes replacing the empty file
└── tests/Feature/   # NEW — VendorShipmentLabelTest, LabelCarrierAdapterTest
```

**Structure Decision**: One additive migration, one new config file
(`vendor_acl.php`), a new Vendor controller/route/request set, and a
targeted change to the existing `ShipmentLabelService` to call the carrier
adapter before falling back to manual entry.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
