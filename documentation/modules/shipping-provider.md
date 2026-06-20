# Shipping Provider Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Shipping\App\Provider`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `public-api.php`
**Priority**: P2 - carrier integrations and tracking automation

## Responsibility

Manages carrier/provider integrations such as Aramex, DHL, FedEx, local couriers, tenant-owned fleet, pickup, and marketplace-delivery networks. Shipping owns shipments; Shipping Provider owns credentials, labels, tracking synchronization, and provider capabilities.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ShippingProvider` | `shipping_providers` | `code`, `name`, `status`, `supports_labels`, `supports_tracking` |
| `TenantShippingProvider` | `tenant_shipping_providers` | `tenant_id`, `provider_id`, encrypted credentials, `status` |
| `ProviderRateQuote` | `provider_rate_quotes` | `tenant_id`, `provider_id`, `shipment_id`, `amount`, `currency_id` (FK→currencies), `expires_at` |
| `ShipmentLabel` | `shipment_labels` | `tenant_id`, `shipment_id`, `provider_id`, `label_path`, `tracking_number` |

## Rules

- Credentials are encrypted and tenant-scoped.
- Provider webhooks validate signatures and idempotency keys.
- Vendor admins create labels only for shipments containing their order items and assigned tenant context.
- Provider downtime falls back to manual shipment workflows.

## TODOs

- [ ] Define provider adapter contract.
- [ ] Add label generation queue and retry strategy.
- [ ] Add tracking poller and webhook ingestion.
