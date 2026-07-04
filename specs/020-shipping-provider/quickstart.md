# Quickstart — Feature 020 Shipping Provider

> Manual validation scenarios the implementer (or reviewer) walks through
> after the branch lands. Run against a seeded local server.

## Seed

```bash
php artisan module:seed ShippingProvider
# or simply php artisan db:seed --class=Modules\\ShippingProvider\\Database\\Seeders\\ShippingProviderDatabaseSeeder
```

The seeder inserts two global providers: `manual` (the default driver) and
`aramex` (placeholder for a real driver), plus an example tenant activation
and one manual rate quote.

## Scenarios

### 1. Admin lists providers

```http
GET /api/admin/v1/shipping-providers
Authorization: Bearer <admin jwt>
```

200 with `data` containing both seeded providers.

### 2. Admin creates a provider

```http
POST /api/admin/v1/shipping-providers
{ "code": "fedex", "name": "FedEx", "supports_tracking": 1 }
```

201 created; duplicate `code` returns 422.

### 3. Tenant enables a provider

```http
POST /api/tenant/v1/shipping-providers/3/enable
Authorization: Bearer <tenant admin jwt>
```

201 on first call, 422 (`already-enabled`) on second.

### 4. Tenant stores credentials (write-only)

```http
PUT /api/tenant/v1/shipping-providers/3/credentials
{ "credentials": { "api_key": "secret" } }
```

200. GET on the parent shows `has_credentials: true` but never the value.

### 5. Tenant creates a manual rate quote

```http
POST /api/tenant/v1/shipping-rate-quotes
{ "provider_id": 3, "currency_id": 1, "amount": 9.99, "expires_at": "2026-07-06T00:00:00Z" }
```

201. Subsequent GET shows `is_expired: false`. Past-date quote shows `true`.

### 6. Tenant uploads a label

```http
POST /api/tenant/v1/shipments/1234/labels   (multipart)
  label: <pdf>, provider_id: 3, tracking_number: "TRK123"
```

201; the resource returns a `label_url`.

### 7. User tracks a shipment

```http
GET /api/user/v1/shipments/1234/track
Authorization: Bearer <user jwt belonging to same tenant>
```

200 with `events` array. Different tenant's user → 404.

### 8. Webhook ingests a tracking event

```http
POST /api/webhooks/shipping-providers/manual
X-Webhook-Id: evt_001
{ "tenant_id": 11, "status": "in_transit", "description": "Departed hub" }
```

202 accepted. Replay with same `X-Webhook-Id` → 200 duplicate. Omit header → 422.

### 9. Cross-tenant isolation

Tenant B attempts `GET /api/tenant/v1/shipping-rate-quotes/{id-of-A}` → 404.

### 10. Driver resolution

POST webhook with `provider = unknown-carrier` → 422 `carrier.unavailable`
(the named binding does not exist).
