# Phase 1 Data Model: Faqs Module — Compliance Audit

## Schema Change

New migration: add nullable `updated_by_id` (unsignedBigInteger) and `updated_by_type` (string) morph columns to `faqs` and `faq_categories`, matching the existing `created_by` morph pair already present. `down()` drops both columns on both tables.

## Existing Entities (schema addition only)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Faq | `faqs` | `tenant_id`, `faq_category_id`, `created_by_id/type`, **`updated_by_id/type` (NEW)** | Yes |
| FaqCategory | `faq_categories` | `tenant_id`, `created_by_id/type`, **`updated_by_id/type` (NEW)** | Yes |

## New Code-Level Components (not schema)

| Class/Method | Purpose |
|---|---|
| `Modules/Faqs/config/vendor_acl.php` | Registers `faqs.show`, `faq-categories.show` vendor-scoped permission keys |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Tenant/Faq/{Store,Update}FaqRequest.php` | `exists:faq_categories,id` (global) | Adds `->where('tenant_id', $tenantId)` |
| `Vendor/FaqController.php`, `Vendor/FaqCategoryController.php` | `auth:vendor-api` only; generic `catch (\Exception $e)` | Adds `vendorPermission:` middleware; explicit not-found (404) vs. logged-500 handling |

## State Transitions

None.
