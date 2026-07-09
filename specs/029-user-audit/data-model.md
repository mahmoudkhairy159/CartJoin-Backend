# Phase 1 Data Model: User Module — Compliance Audit

No new entities, no schema migration — `user_addresses` and the `default_shipping_address_id`/`default_billing_address_id` pointer columns already exist.

## Existing Entities (unchanged schema, gaining an API surface)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| User | `users` | tenant_id, globally-unique username/email/phone/normalized_phone, default_shipping_address_id, default_billing_address_id | Yes (already correct) |
| UserAddress | `user_addresses` | tenant_id, user_id, type (enum), label, phone, address, latitude, longitude, city_id, state_id, country_id, postal_code | Yes (via user; API surface added by this plan) |

## New Code-Level Components (not schema)

| Class | Purpose |
|---|---|
| `UserAddressController` (User surface) | index/show/store/update/destroy + `setDefaultShipping`/`setDefaultBilling` actions, scoped to `Auth::guard('user-api')->user()->id` |
| `UserAddressServiceInterface`/`UserAddressService` | Standard CRUD + calls `UserAddress::setAsDefaultShipping()`/`setAsDefaultBilling()`; on delete, clears the owning `User`'s pointer if it referenced the deleted address |
| `UserAddressRepository` | Extends `CustomBaseRepository`; all queries scoped by `user_id` |
| `UserAddressFilter` | `userId()` filter (always force-applied by the controller, mirroring `UserFilter::tenantId()`) |
| `Store/UpdateUserAddressRequest` | Standard Form Requests extending `BaseFormRequest` |
| `UserAddressResource`/`BaseUserAddressResource`/`UserAddressCollection` | Standard Resource split |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `UserController::setFcmToken()` | Unroutable dead method | Removed, along with `UpdateFcmTokenRequest` and any now-unused `setFcmToken()` on `UserService`/`UserRepository` (verified unused elsewhere before removal) |
| `User`, `UserAddress`, `OTP`, `FcmToken`, `UserAuthProvider`, + 16 other files | No `strict_types` | `declare(strict_types=1);` added |

## State Transitions

None new. Address default-selection remains the existing single-pointer-column mechanism (no per-row "is_default" flag); deletion of a default address transitions the pointer from "set" to "null" (new behavior, REQ-029-001's edge case), otherwise no lifecycle change.
