# Data Model: ShippingProvider Module Audit

## New Migration

**`add_vendor_label_purchase_enabled_to_tenant_shipping_providers_table`**:
adds `vendor_label_purchase_enabled` (boolean, `default(false)`) to
`tenant_shipping_providers`. Additive, correct `down()` dropping the column.
Defaults `false` for every existing row — no tenant silently gains vendor
label-purchase capability on deploy, per Clarifications.

## Entities (mostly unchanged)

### TenantShippingProvider (`tenant_shipping_providers` table)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` / `provider_id` | bigint unsigned, FKs | Unique pair |
| `credentials` | text, encrypted write-only | Unchanged |
| `is_active` / `status` | boolean / enum | Unchanged |
| `vendor_label_purchase_enabled` | **boolean, default `false` — NEW (REQ-048-001)** | Gates whether the Vendor label-creation surface is usable for this provider |

### ShipmentLabel (`shipment_labels` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `tenant_id` | bigint unsigned, FK | — |
| `shipment_id` | bigint unsigned | Soft ref to `Modules\Shipping`'s `Shipment` |
| `provider_id` | bigint unsigned, FK | — |
| `label_path` / `tracking_number` | nullable varchar | Now populated by `CarrierInterface::createLabel()` when available (REQ-048-002), or manually when not |

## New Contract Method

**`CarrierInterface::createLabel(ShipmentLabelRequestDTO $dto): LabelResult`**
— added to the existing `Modules\ShippingProvider\App\Contracts\CarrierInterface`
(already defines `createShipment`/`trackShipment`/`cancelShipment` per the
doc; label creation is the natural fourth method). `ManualCarrier`'s
implementation returns a "not supported" result, causing the service to fall
back to manual entry — preserving today's behavior exactly when only
`ManualCarrier` is configured (which is the only driver that exists today).

## State / Lifecycle

No new states. `ShipmentLabel` gains no new lifecycle — it is still a
single-write record, just populated by a different (adapter-first)
mechanism.
