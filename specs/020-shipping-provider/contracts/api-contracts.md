# API Contracts — Feature 020 Shipping Provider

All endpoints use the standard `{data, success, statusCode, message}` envelope
from `ApiResponseTrait`. Form request failures return `{errors, message, 422}`.
Cross-tenant resource access returns **404, not 403** (Principle I).

## 1. Admin surface — `/api/admin/v1/shipping-providers`

Guard: `admin-api`. Middleware: `permission:shipping-providers.*`.

| Method | Path | Permission | Action |
|---|---|---|---|
| GET | `/shipping-providers` | `shipping-providers.show` | List + filter + paginate |
| POST | `/shipping-providers` | `shipping-providers.create` | Create provider |
| GET | `/shipping-providers/{id}` | `shipping-providers.show` | Show |
| PUT | `/shipping-providers/{id}` | `shipping-providers.update` | Update |
| DELETE | `/shipping-providers/{id}` | `shipping-providers.destroy` | Delete |

### POST/PUT request body

```json
{
  "code": "aramex",
  "name": "Aramex",
  "is_active": 1,
  "supports_labels": 1,
  "supports_tracking": 1
}
```

`code` unique globally. All flags optional on update.

## 2. Tenant surface — `/api/tenant/v1`

Guard: `tenant-api`. Middleware: `tenantPermission:*`. `tenant_id` from
`Auth::guard('tenant-api')->user()->tenant_id` — **never the body**.

### 2a. Tenant shipping providers — `/tenant/shipping-providers`

| Method | Path | Permission | Action |
|---|---|---|---|
| GET | `/shipping-providers` | `shipping-providers.show` | List this tenant's enabled providers |
| POST | `/shipping-providers/{providerId}/enable` | `shipping-providers.enable` | Enable provider for tenant |
| PUT | `/shipping-providers/{providerId}/credentials` | `shipping-providers.credentials` | Update encrypted credentials |
| POST | `/shipping-providers/{providerId}/activate` | `shipping-providers.enable` | Toggle `is_active=1` |
| POST | `/shipping-providers/{providerId}/deactivate` | `shipping-providers.enable` | Toggle `is_active=0` |
| DELETE | `/shipping-providers/{providerId}` | `shipping-providers.destroy` | Detach provider from tenant |

**Credentials body** (write-only):

```json
{
  "credentials": { "api_key": "...", "api_secret": "..." }
}
```

The response never echoes `credentials`. Resources surface `has_credentials: bool`.

### 2b. Provider rate quotes — `/tenant/shipping-rate-quotes`

| Method | Path | Permission | Action |
|---|---|---|---|
| GET | `/shipping-rate-quotes` | `shipping-rate-quotes.show` | List (filtered, excludes expired by default) |
| POST | `/shipping-rate-quotes` | `shipping-rate-quotes.create` | Create manual quote |
| GET | `/shipping-rate-quotes/{id}` | `shipping-rate-quotes.show` | Show |
| DELETE | `/shipping-rate-quotes/{id}` | `shipping-rate-quotes.destroy` | Delete |

**Create body**:

```json
{
  "provider_id": 3,
  "currency_id": 1,
  "amount": 9.99,
  "expires_at": "2026-07-06T00:00:00Z",
  "metadata": { "service": "express" }
}
```

`shipment_id` optional. `tenant_id` injected server-side.

### 2c. Shipment labels — `/tenant/shipments/{shipmentId}/labels`

| Method | Path | Permission | Action |
|---|---|---|---|
| GET | `/shipments/{shipmentId}/labels` | `shipping-labels.show` | List labels for shipment |
| POST | `/shipments/{shipmentId}/labels` | `shipping-labels.create` | Upload label + tracking number |
| DELETE | `/shipments/{shipmentId}/labels/{id}` | `shipping-labels.destroy` | Delete label |

**Create body** (multipart): `label` (file) + `provider_id` + `tracking_number`.

## 3. User surface — `/api/user/v1`

Guard: `user-api`.

| Method | Path | Action |
|---|---|---|
| GET | `/shipments/{id}/track` | Resolves shipment (tenant-scoped from session) → returns latest tracking events |

**Response**:

```json
{
  "data": {
    "shipment_id": 1234,
    "status": "in_transit",
    "tracking_number": "TRK123",
    "events": [
      { "status": "in_transit", "description": "...", "occurred_at": "..." }
    ]
  }
}
```

Wrong-tenant `id` → 404 (Principle I).

## 4. Webhook surface — `/api/webhooks/shipping-providers/{provider}`

Unauthenticated (signed, not JWT). `provider` is the provider `code`
(e.g. `manual`, `aramex`). Resolves the carrier driver through
`CarrierInterface` named binding.

### POST request

- Header `X-Webhook-Id: <idempotency key>` (required, used for dedupe).
- Header `X-Carrier-Signature: <hmac>` (verified by driver).
- Body: carrier payload (any shape; `tenant_id` must be present for routing).

**Response**: `202 Accepted` on success, `200 OK` if duplicate (idempotent
replay), `401` on signature failure (real driver only), `422` if
`tenant_id` missing.

## 5. Service-layer contracts (PHP interfaces)

```php
// Modules/ShippingProvider/App/Contracts/CarrierInterface.php
interface CarrierInterface
{
    /** @return array<int, array{provider_id: int, amount: string, currency_id: int, expires_at?: ?string}> */
    public function getRates(int $tenantId, int $providerId, array $address): array;

    public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel;

    public function verifyWebhookSignature(\Illuminate\Http\Request $request, string $rawBody): bool;

    /** @return array{status: string, description: ?string, occurred_at: ?string} */
    public function normalizeTrackingEvent(array $payload): array;
}
```

```php
// Modules/ShippingProvider/App/Contracts/ShippingProviderServiceInterface.php
interface ShippingProviderServiceInterface extends BaseServiceInterface
{
    public function listTenantProviders(int $tenantId): LengthAwarePaginator;
    public function enableForTenant(int $tenantId, int $providerId): TenantShippingProvider;
    public function updateCredentials(int $tenantId, int $providerId, array $credentials): bool;
    public function toggleActive(int $tenantId, int $providerId, bool $active): bool;
    public function detachFromTenant(int $tenantId, int $providerId): bool;
}
```

```php
// Modules/ShippingProvider/App/Contracts/ProviderRateQuoteServiceInterface.php
interface ProviderRateQuoteServiceInterface extends BaseServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;
    public function createForTenant(int $tenantId, array $data): ProviderRateQuote;
}
```

```php
// Modules/ShippingProvider/App/Contracts/ShipmentLabelServiceInterface.php
interface ShipmentLabelServiceInterface extends BaseServiceInterface
{
    public function listForShipment(int $tenantId, int $shipmentId): Collection;
    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel;
}
```

```php
// Modules/ShippingProvider/App/Contracts/ShipmentTrackingServiceInterface.php
interface ShipmentTrackingServiceInterface
{
    /** @return array{shipment_id: int, status: string, tracking_number: ?string, events: array} */
    public function track(int $tenantId, int $shipmentId): ?array;
}
```

```php
// Modules/ShippingProvider/App/Contracts/ShippingWebhookServiceInterface.php
interface ShippingWebhookServiceInterface
{
    /** @return array{status: int, message: string} */
    public function ingest(string $providerCode, string $rawBody, array $headers): array;
}
```

## 6. Resource shapes

```json
// Admin/Tenant ShippingProviderResource
{
  "id": 1, "code": "aramex", "name": "Aramex",
  "is_active": 1, "supports_labels": 1, "supports_tracking": 1
}

// TenantShippingProviderResource (tenant-owned)
{
  "id": 7, "provider_id": 3, "tenant_id": 11,
  "is_active": 1, "has_credentials": true,
  "provider": { "id": 3, "code": "aramex", "name": "Aramex", ... }
  // credentials NEVER serialized
}

// ProviderRateQuoteResource
{
  "id": 42, "tenant_id": 11, "provider_id": 3,
  "amount": "9.99", "currency_id": 1, "currency_code": "USD",
  "expires_at": "2026-07-06T00:00:00.000000Z",
  "metadata": { "service": "express" },
  "is_expired": false
}

// ShipmentLabelResource
{
  "id": 9, "tenant_id": 11, "shipment_id": 1234, "provider_id": 3,
  "label_url": "https://...", "tracking_number": "TRK123"
}
```

## 7. Error matrix

| Condition | Status | Message key |
|---|---|---|
| Provider code collision (admin) | 422 | validation |
| Tenant enabling an already-enabled provider | 422 | `shippingprovider::app.tenant.already-enabled` |
| Cross-tenant provider/quote/label access | 404 | `basemodule::app.not-found` |
| Webhook missing `X-Webhook-Id` | 422 | `shippingprovider::app.webhook.id-missing` |
| Webhook missing `tenant_id` in body | 422 | `shippingprovider::app.webhook.tenant-missing` |
| Duplicate `X-Webhook-Id` (replay) | 200 | `shippingprovider::app.webhook.duplicate` |
| Webhook signature failure (real driver) | 401 | `shippingprovider::app.webhook.signature-invalid` |
| Carrier driver unbound for `code` | 422 | `shippingprovider::app.carrier.unavailable` |
