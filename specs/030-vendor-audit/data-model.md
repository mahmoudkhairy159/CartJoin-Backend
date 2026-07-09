# Phase 1 Data Model: Vendor Module — Compliance Audit

## Schema Change

| Table | Before | After |
|---|---|---|
| `vendors` | Has an unused `name` column (never fillable/written) | Column dropped |

## Existing Entities (otherwise unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Vendor | `vendors` | Global org, no tenant_id | No (correct) |
| TenantVendor | `tenant_vendors` | tenant_id, vendor_id (composite unique), status | Dual |
| VendorAddress | `vendor_addresses` | vendor_id | Vendor-scoped; portal gains tenant dimension |
| VendorDocument | `vendor_documents` | vendor_id | Vendor-scoped |
| VendorPayoutAccount | `vendor_payout_accounts` | vendor_id, tenant_id (composite unique) | Dual (already stores both, now validates both) |

## New Code-Level Components (not schema)

| Class | Purpose |
|---|---|
| `ResolveVendorTenantMiddleware` | Reads `X-Tenant-ID`, validates `tenant_vendors` row for `(auth.vendor_id, tenant_id)` with `status=approved`; 404 if absent; merges resolved `tenant_id` into the request |
| `Modules/Vendor/config/tenant_acl.php` | Registers `tenant-vendors.*` and tenant-scoped `vendor-addresses.*`/`vendor-payout-accounts.*` keys |
| `Modules/Vendor/config/vendor_acl.php` | Registers `vendor-documents.*`, `vendor-payout-accounts.*` keys used by vendor-portal controllers |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Vendor/{VendorController,VendorAddressController,VendorDocumentController,VendorPayoutAccountController}` | Scoped by `vendor_id` only | Scoped by `vendor_id` AND the middleware-resolved `tenant_id` |
| `VendorAddressRepository::findOneByVendorId`, `VendorPayoutAccountRepository`'s equivalent | `WHERE vendor_id = ?` | `WHERE vendor_id = ? AND tenant_id = ?` |
| `TenantVendorController.php:71,76`, `Tenant/VendorAddressController.php:53`, `Tenant/VendorPayoutAccountController.php:63` | `with: ['vendor']` | `with: ['vendor.translations']` |

## State Transitions

None new — `TenantVendor.status` state machine is unchanged; this plan only adds an *enforcement* check (is the relationship approved) at the vendor-portal request boundary, not a new state or transition.
