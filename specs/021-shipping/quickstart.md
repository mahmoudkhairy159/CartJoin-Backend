# Quickstart — Feature 021 Shipping Module

Manual validation scenarios. Run with seeded data + valid JWTs.

## Setup

```bash
php artisan migrate --graceful
php artisan db:seed --class=Modules\\Shipping\\Database\\Seeders\\ShippingDatabaseSeeder
```

## Scenarios

### 1. Tenant admin creates a zone with city + state regions

```http
POST /api/tenant/v1/shipping/zones
Authorization: Bearer <tenant-admin-jwt>
Content-Type: application/json

{ "name": "Cairo Metro", "is_active": true, "sort_order": 1,
  "regions": [
    { "regionable_type": "city", "regionable_id": 1 },
    { "regionable_type": "state", "regionable_id": 1 }
  ] }
```
**Expect:** 201 + message. GET the zone back → regions eager-loaded with the
area entities.

### 2. Tenant admin adds a flat-rate method + rate

```http
POST /api/tenant/v1/shipping/zones/{zone}/methods
{ "name": "Standard", "type": "flat_rate", "is_active": true, "estimated_days": 3 }

POST /api/tenant/v1/shipping/methods/{method}/rates
{ "min_order_amount": 0, "max_order_amount": 1000, "rate": "15.00" }
```
**Expect:** both 201.

### 3. Wrong-tenant zone access → 404

Switch to a second tenant's JWT. `GET /api/tenant/v1/shipping/zones/{zone-from-step-1}`.
**Expect:** 404, not 403.

### 4. Cart shipping estimate resolves the zone

```http
POST /api/user/v1/cart/shipping-estimate
{ "address": { "country_id": 1, "state_id": 1, "city_id": 1 } }
```
**Expect:** 200 with `data: [{ method: "Standard", rate: "15.00", eta: "3 days" }]`.

### 5. Cart estimate with no matching zone → empty array

```http
POST /api/user/v1/cart/shipping-estimate
{ "address": { "country_id": 99, "state_id": 99, "city_id": 99 } }
```
**Expect:** 200 with `data: []` (not an error).

### 6. Tenant admin creates a shipment manually (post-checkout)

```http
PUT /api/tenant/v1/shipments/{shipment-id}
{ "status": "dispatched", "carrier": "manual", "tracking_number": "TRK-001" }
```
**Expect:** 200, `shipped_at` stamped.

### 7. Tenant admin posts a tracking event

```http
POST /api/tenant/v1/shipments/{shipment-id}/events
{ "status": "in_transit", "description": "Hub scan", "location": "Cairo hub",
  "occurred_at": "2026-07-04T12:00:00Z" }
```
**Expect:** 201 with the event resource.

### 8. Vendor creates a shipment for an order containing its products

```http
POST /api/vendor/v1/shipments
Authorization: Bearer <vendor-admin-jwt>
{ "order_id": 88, "shipping_method_id": 3, "carrier": "manual",
  "tracking_number": "VND-001" }
```
**Expect:** 201, `vendor_id` stamped on the shipment.

### 9. Vendor cannot ship an order without its products → 404

Vendor B (no items in order 88) repeats scenario 8.
**Expect:** 404.

### 10. User tracks their shipment

```http
GET /api/user/v1/shipments/{shipment-id}/tracking
Authorization: Bearer <user-jwt>
```
**Expect:** 200 with shipment + events array. Another user's shipment → 404.
