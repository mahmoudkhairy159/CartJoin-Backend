# Shipping Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Shipping`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`, public (carrier webhooks)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`, `public-api.php`
**Priority**: P1 — needed for shipping estimation at cart time and checkout

## Responsibility

Manages the full shipping infrastructure: zone definition (geographic regions),
shipping methods per zone, rate rules per method, shipment record creation and
lifecycle management, tracking updates, and optional carrier API integration.
The `ShippingCalculatorService` resolves applicable methods and rates given a
customer address and cart contents.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ShippingZone` | `shipping_zones` | `tenant_id`, `name`, `is_active`, `sort_order` |
| `ShippingZoneRegion` | `shipping_zone_regions` | `shipping_zone_id`, `region_type` (country\|state\|city), `region_id` |
| `ShippingMethod` | `shipping_methods` | `tenant_id`, `shipping_zone_id`, `name`, `type` (flat_rate\|weight_based\|free\|pickup), `is_active`, `sort_order`, `estimated_days`, `carrier` |
| `ShippingRate` | `shipping_rates` | `shipping_method_id`, `tenant_id`, `min_order_amount`, `max_order_amount`, `min_weight`, `max_weight`, `rate`, `is_free` |
| `Shipment` | `shipments` | `tenant_id`, `order_id`, `status` (pending\|picked\|packed\|dispatched\|in_transit\|delivered\|returned), `carrier`, `tracking_number`, `tracking_url`, `shipping_method_id`, `shipped_at`, `delivered_at` |
| `ShipmentEvent` | `shipment_events` | `shipment_id`, `tenant_id`, `status`, `description`, `location`, `occurred_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ShippingServiceInterface` | `ShippingService` |
| `ShippingCalculatorServiceInterface` | `ShippingCalculatorService` |
| `CarrierInterface` | `ManualCarrier`, `AramexCarrier`, `BostaCarrier` (future) |

### Key Service Methods — ShippingCalculatorService
- `resolveZone(array $address, int $tenantId): ?ShippingZone` — city → state → country fallback
- `getAvailableMethods(Cart $cart, array $address): Collection` — returns `ShippingOptionCollection`
- `calculateRate(ShippingMethod $method, Cart $cart): float`

### Key Service Methods — ShippingService
- `createShipment(Order $order, int $methodId): Shipment`
- `updateStatus(Shipment $shipment, string $status, array $meta = []): Shipment`
- `addTracking(Shipment $shipment, string $carrier, string $trackingNumber, ?string $trackingUrl): Shipment`
- `addEvent(Shipment $shipment, array $eventData): ShipmentEvent`
- `handleCarrierWebhook(Request $request, string $carrier): void`

## Zone Resolution Algorithm

```
Given: customer address (city_id, state_id, country_id)

1. Find zones with a matching city_id in shipping_zone_regions
2. If none → find zones with matching state_id
3. If none → find zones with matching country_id
4. If none → no shipping available for this address → return empty collection
```

First matching zone wins. For each matched zone, return all active methods with
computed rates for the current cart.

## Shipment Status Lifecycle

```
pending
  └── picked       (items picked from warehouse)
       └── packed   (items packaged)
            └── dispatched   (handed to carrier)
                 └── in_transit   (tracking events arriving)
                      ├── delivered   (confirmed delivered)
                      └── returned    (returned to sender)
```

Every transition creates a `shipment_events` record.

## ACL Permission Keys (`config/acl.php`)

```
shipping.zones.manage
shipping.methods.manage
shipping.rates.manage
shipping.shipments.show
shipping.shipments.update
shipping.export
```

## API Endpoints

```
// Admin surface
GET              /api/admin/shipments           (cross-tenant)

// Tenant admin surface
GET|POST         /api/tenant/shipping/zones
GET|PUT|DELETE   /api/tenant/shipping/zones/{zone}
GET|POST         /api/tenant/shipping/zones/{zone}/methods
GET|PUT|DELETE   /api/tenant/shipping/methods/{method}
GET|POST         /api/tenant/shipping/methods/{method}/rates
PUT|DELETE       /api/tenant/shipping/rates/{rate}

GET              /api/tenant/shipments
GET|PUT          /api/tenant/shipments/{shipment}
POST             /api/tenant/shipments/{shipment}/tracking  { carrier, tracking_number, url }
POST             /api/tenant/shipments/{shipment}/events    { status, description, location }

// Customer surface
GET              /api/orders/{order}/shipments
GET              /api/shipments/{shipment}/tracking

// Carrier webhook surface (public, signature-verified)
POST             /webhooks/shipping/{carrier}
```

## Carrier Integration

**Phase 1 (Manual)**: Tenant admin enters tracking numbers manually.

**Phase 2 (API)**: Carrier drivers implement `CarrierInterface`:
```php
interface CarrierInterface
{
    public function createShipment(ShipmentDTO $dto): ShipmentResult;
    public function trackShipment(string $trackingNumber): TrackingStatus;
    public function cancelShipment(string $providerShipmentId): bool;
}
```
Supported carriers (future): Aramex, DHL, FedEx, Bosta, J&T.

Carrier webhooks follow the same idempotency and queuing pattern as payment
webhooks (`shipment_events.idempotency_key`).

## Domain Events

| Event | Fired When | Listener Action |
|---|---|---|
| `ShipmentCreated` | Shipment record created | — |
| `ShipmentStatusUpdated` (dispatched) | Status → dispatched | Email + push + SMS to customer |
| `ShipmentDelivered` | Status → delivered | Push to customer, update order |

## Database Notes

- Index: `INDEX(tenant_id, order_id)`, `INDEX(tenant_id, status, created_at)`
- Index: `INDEX(tracking_number)` on shipments
- Index: `INDEX(shipment_id)` on shipment_events

## Dependencies

`Core`, `Tenant`, `Area`, `Order`, `Notification`
