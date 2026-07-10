# API Contract Deltas: ShippingProvider Module — Compliance Audit

## Vendor surface (`api/vendor/v1/shipments/{shipmentId}/labels`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /shipments/{shipmentId}/labels` | `auth:vendor-api` + `vendorPermission:vendor.shipping-labels.show` | List labels for own sub-order shipment |
| `POST /shipments/{shipmentId}/labels` | `auth:vendor-api` + `vendorPermission:vendor.shipping-labels.create` | Create a label — 404 if not owned/approved, rejected if `vendor_label_purchase_enabled` is false for the provider |

## Tenant surface (`api/tenant/v1/shipments/{shipmentId}/labels`) — behavior change

| Route | Before | After |
|---|---|---|
| `POST /shipments/{shipmentId}/labels` | Persists whatever `label_path`/`tracking_number` the request supplies | Attempts `CarrierInterface::createLabel()` first; falls back to request-supplied fields only when no adapter is available or it fails |

## Internal contract — `CarrierInterface` (extended)

| Method | Added by |
|---|---|
| `createLabel(ShipmentLabelRequestDTO $dto): LabelResult` | This spec — `ManualCarrier` returns a "not supported" result, preserving today's fallback behavior exactly |

## Response shape

`ShipmentLabelResource` gains no new fields — `label_path`/`tracking_number`
are already exposed; only their source (adapter vs. manual input) changes.
The new Vendor `ShipmentLabelResource`/`ShipmentLabelCollection` mirror the
existing Tenant resource shape exactly.
