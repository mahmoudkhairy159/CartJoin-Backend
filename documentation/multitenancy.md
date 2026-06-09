# Multitenancy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Strategy

Single-database multitenancy. All tenant data shares one database schema.
Tenant isolation is enforced entirely at the **application layer** via a
`tenant_id` column present on every tenant-owned table.

## Tenant Resolution

Every request to a tenant-scoped endpoint must resolve which tenant is active
before any business logic runs. Resolution order (first match wins):

1. **Authenticated tenant-admin**: derived from `tenantAdmin->tenant_id`
2. **Authenticated vendor admin**: resolved from `X-Tenant-ID` header, then
   validated against `tenant_vendors WHERE vendor_id = ? AND status = approved`
   via `ResolveVendorTenantMiddleware`
3. **Subdomain**: `acme.yourplatform.com` → match `tenant_domains.domain`
4. **Custom domain**: `shop.acme.com` → match `tenant_domains.domain`
5. **Header**: `X-Tenant-ID: 42` — for API clients and mobile apps
6. **Route prefix**: `/api/tenant/{tenantCode}/...` — for admin-managed surfaces

Implementation: `ResolveTenantMiddleware` sets `app()->instance('current_tenant', $tenant)`
and calls `TenantScope::setCurrentTenantId($tenant->id)` so all tenant-owned
models apply the correct filter automatically.

If no tenant resolves on a tenant-scoped route, return **404** (not 401 or 403)
to avoid leaking tenant existence.

## TenantScope Global Scope

Apply a `TenantScope` Eloquent global scope on every tenant-owned model:

```php
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if ($tenantId = static::getCurrentTenantId()) {
            $builder->where($model->getTable() . '.tenant_id', $tenantId);
        }
    }
}
```

Register on each model in `booted()`:
```php
protected static function booted(): void
{
    static::addGlobalScope(new TenantScope());
}
```

Platform admin queries that need cross-tenant access use:
```php
Model::withoutGlobalScope(TenantScope::class)->...
```

## Tenant Isolation Rules

| Rule | Detail |
|---|---|
| Every tenant-owned table has `tenant_id` | FK → `tenants.id`, indexed |
| Customer-owned records carry both | `tenant_id` AND `user_id` |
| Vendor-owned records carry both | `tenant_id` AND `vendor_id` |
| Global lookup tables intentionally omit `tenant_id` | countries, states, cities, colors, tags, area data |
| Unique constraints are tenant-scoped | `UNIQUE(tenant_id, slug)`, `UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, code)` |
| `tenant_id` is NEVER accepted from request body | Always derived from the resolved tenant context |
| Cross-tenant reads require explicit platform-admin authority | Only platform-admin routes bypass TenantScope |

## Vendor Multi-Tenancy Special Case

Vendors are the **only actor that breaks the simple tenant-owned model**.

| Entity | `tenant_id` | Explanation |
|---|---|---|
| `vendors` | ✗ (none) | Vendor is a global organization, not owned by any single tenant |
| `vendor_admins` | ✗ (none) | Vendor admin belongs to the vendor org, not a tenant |
| `tenant_vendors` | ✓ + `vendor_id` | The **relationship** is tenant-scoped (approval, commission) |
| `vendor_payout_accounts` | ✓ + `vendor_id` | Payout config is per vendor-tenant pair |
| Products managed by vendors | ✓ + `vendor_id` | Product lives on a specific tenant but is owned by vendor |

**Vendor admin scope rule**: A vendor admin request must always be validated
against `tenant_vendors WHERE vendor_id = auth.vendor_id AND tenant_id = current_tenant AND status = approved`.
This check happens in `ResolveVendorTenantMiddleware` on every request.

## Commerce Data Isolation

| Module | `tenant_id` | Additional scope |
|---|---|---|
| Auth | varies | Guard-specific provider; vendor sessions require validated tenant workspace |
| Settings | ✓ where tenant/vendor-specific | `vendor_id` for vendor-tenant settings |
| Branch | ✓ | optional `vendor_id` in branch access pivot |
| Category | ✓ | — |
| Brand | ✓ | — |
| Vendor | ✗ on `vendors`; ✓ on pivot | `tenant_vendors` validates marketplace relationship |
| VendorAdmin | ✗ | `vendor_id`; tenant resolved per request |
| Product | ✓ | `vendor_id` for vendor-owned listings |
| ProductVariant | ✓ | via `product_id` → `tenant_id` |
| Pricing | ✓ | `customer_group_id`, `vendor_id`, currency where applicable |
| Banner | ✓ | — |
| FlashSale | ✓ | — |
| Promotion | ✓ | product/category/customer eligibility |
| FAQ | ✓ | — |
| CMS | ✓ | locale and publish status |
| ContactMessage | ✓ | `user_id` (nullable) |
| Wishlist | ✓ | `user_id` |
| Cart | ✓ | `user_id` (nullable for guests) |
| CartItem | ✓ | via `cart_id` |
| Coupon | ✓ | — |
| Order | ✓ | `user_id` (nullable for guest checkout) |
| OrderItem | ✓ | snapshots only |
| InventoryBalance | ✓ | `variant_id`, `location_id` |
| InventoryReservation | ✓ | `variant_id`, polymorphic `referenceable` |
| PaymentIntent | ✓ | `order_id` |
| Payment | ✓ | `order_id` |
| Refund | ✓ | `order_id`, `payment_id`, optional vendor item scope |
| Shipment | ✓ | `order_id` |
| ShippingZone | ✓ | — |
| ShippingProvider | ✓ for tenant credentials | global provider catalog |
| Address | ✓ | `user_id`, `branch_id`, `order_id`, or `vendor_id` by owner |
| Review | ✓ | `user_id`, `product_id`, verified purchase |
| Return/RMA | ✓ | `order_id`, `user_id`, optional `vendor_id` |
| Tax | ✓ | area/zone and product tax class |
| Commission | ✓ | `vendor_id`, `order_item_id` |
| Settlement/Payout | ✓ | `vendor_id`, settlement period |
| StoreCredit/Wallet | ✓ | `user_id`, currency |
| SupportTicket | ✓ | polymorphic creator/assignee, optional `vendor_id` |
| Dashboard | ✓ | actor-specific cache keys |
| Report | ✓ | platform admins may aggregate across tenants |
| AuditLog | ✓ nullable | platform-level logs may omit tenant; vendor logs include `vendor_id` |
| MediaUpload | ✓ for tenant media | `owner_type`, `owner_id`, optional `vendor_id` |
| ImportExport | ✓ | actor guard and optional `vendor_id` |
| Localization | ✓ | locale and fallback chain |
| Search | ✓ | index/filter by tenant, locale, visibility |
| RecommendationEngine | ✓ | tenant-local behavior signals only |
| MarketplaceOperations | ✓ | `vendor_id`, queue/status owner, escalation actor |

## Index Strategy for Tenant-Owned Tables

Every tenant-owned table must have the following minimum indexes:

```sql
-- Basic tenant filter
INDEX(tenant_id)

-- Status-filtered queries (most commerce tables)
INDEX(tenant_id, status)

-- Date-range queries
INDEX(tenant_id, created_at)

-- Storefront catalog queries
INDEX(tenant_id, is_active, published_at)

-- Customer-owned record queries
INDEX(tenant_id, user_id, created_at)

-- Slug / code lookups
UNIQUE(tenant_id, slug)   -- or code/sku
```

## Tenant Settings

Each tenant configures their commerce settings in `tenant_settings`:

| Setting | Default | Purpose |
|---|---|---|
| `currency` | `USD` | Displayed and stored currency |
| `timezone` | `UTC` | Order timestamps, scheduled jobs |
| `tax_mode` | `none` | `inclusive`, `exclusive`, or `none` |
| `tax_percentage` | `0` | Default tax rate |
| `payment_gateway` | `cod` | Active payment provider |
| `shipping_origin_country_id` | — | For shipping rate and carrier calculation |
| `allow_guest_checkout` | `true` | Enable/disable guest carts |
| `marketplace_mode` | `multi_vendor` | `single_vendor` or `multi_vendor`; architecture supports both without removing vendor safeguards |
| `vendor_marketplace_enabled` | `true` | Enables vendor onboarding, vendor-admin workspace switching, commission, and settlement |
| `low_stock_threshold` | `5` | Default low-stock alert trigger |

## Multi-Tenant Security Checklist

Before any new endpoint or service method ships, verify:

- [ ] `tenant_id` is derived from `app('current_tenant')`, never from request body
- [ ] All `exists:` validation rules include `.where('tenant_id', currentTenantId())`
- [ ] All `unique:` validation rules include tenant-scoped WHERE clause
- [ ] No cross-tenant data leak is possible in the query path
- [ ] Platform-admin cross-tenant access is guarded by `auth:admin` + permission check
- [ ] Error responses return 404 (not 403) when a resource from another tenant is requested

### Additional Checks for Vendor Routes

- [ ] Every `auth:vendor` endpoint runs `ResolveVendorTenantMiddleware` (validates `tenant_vendors.status = approved`)
- [ ] Vendor queries are dual-scoped: `WHERE vendor_id = auth('vendor')->user()->vendor_id AND tenant_id = currentTenantId()`
- [ ] Vendor admins cannot see another vendor's products, orders, or inventory even on the same tenant
- [ ] Vendor admins cannot approve their own application to a tenant
- [ ] Vendor admin login requires `tenant_id` — validate the approved relationship before issuing token
