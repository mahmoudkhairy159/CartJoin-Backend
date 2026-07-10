# Data Model: Shipping Module Audit

No schema changes. This audit is a logic-layer fix; the entities below are
documented as-is (already implemented) to record the fields the new checks
depend on.

## Entities (unchanged)

### Shipment (`shipments` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK → `tenants` | Now correctly resolvable for Vendor requests per REQ-047-001 |
| `vendor_id` | nullable bigint unsigned | Soft ref to the fulfilling vendor |
| `order_id` | bigint unsigned, soft ref (no FK) | — |
| `status` | tinyint → `ShipmentStatus` enum | Unchanged |

### Relevant fields on upstream entities (read-only from Shipping's perspective)

| Entity | Field | Used by |
|---|---|---|
| `tenant_vendors` (Vendor module) | `tenant_id`, `vendor_id`, `status` | REQ-047-002's new approved-link check |
| `VendorAdmin` (VendorAdmin module) | *(no `tenant_id` column — this is the confirmed root cause of REQ-047-001)* | — |

## New Validation Rule (logic-only, no schema change)

**Rule**: A Vendor-guard Shipping request's effective tenant context MUST
come from the resolved `X-Tenant-Id` header (or query fallback), never from
a `VendorAdmin` attribute; and the `(tenant_id, vendor_id)` pair MUST have an
`approved` row in `tenant_vendors` before any Vendor shipment action proceeds.

- **Enforced in**: `App\Traits\ResolvesTenantContext::resolvedTenantId()`
  (REQ-047-001, repo-wide) and `Modules\Shipping\App\Services\ShipmentService`
  (REQ-047-002, Shipping-local).

No new column, index, or migration is introduced — both rules read
already-existing columns (`tenant_vendors.status`) or an already-available
request header.

## State / Lifecycle

No new states. `Shipment`'s existing lifecycle (`pending → picked → packed →
dispatched → in_transit → {delivered | returned}`) is unchanged; this audit
only affects *who is allowed to reach* the Vendor-scoped mutation methods,
not the lifecycle itself.
