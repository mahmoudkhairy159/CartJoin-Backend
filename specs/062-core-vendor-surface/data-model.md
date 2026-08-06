# Data Model: Core Vendor Surface Hardening

No schema changes are required.

## Authorization relationship used by the request

```text
VendorAdmin.vendor_id
        │
        ├── authenticated by vendor-api
        │
        ▼
TenantVendor(vendor_id, tenant_id, status=APPROVED)
                            ▲
                            │
                    X-Tenant-ID header
```

The middleware validates this relationship once and stores the resolved tenant ID in request input/attributes for downstream consumers. Core's endpoints do not query tenant-owned rows, but the authorization relationship is still mandatory.

## Existing entities

| Entity | Relevant fields | Rule |
|---|---|---|
| VendorAdmin | `vendor_id`, `role_id`, `is_active`, `blocked` | Authenticated identity supplies vendor scope |
| TenantVendor | `vendor_id`, `tenant_id`, `status` | Exact pair must exist with approved status |
| Color | `id`, `code`, translations | Platform-wide; no tenant filter |
| Tag | `id`, `name`, `is_active` | Platform-wide; no tenant filter |
| CoreConfig | `key`, `value`, `section` | Vendor read limited to general + contacts |

## Request state transition

1. No authenticated vendor: continue so `auth:vendor-api` produces 401.
2. Authenticated vendor + missing/invalid header: 404.
3. Valid header + absent or non-approved relationship: 404.
4. Approved relationship: merge validated `tenant_id`, cache it in request attributes, continue to auth/permission/controller.
