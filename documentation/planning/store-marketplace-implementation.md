# Store and Marketplace implementation record

Date: 17 November 2026. Product roadmap: CartJoin-Client-Docs `/docs/en/roadmap` and `/docs/ar/roadmap`.

## Confirmed product boundary

Customers will be centralized: one credential account usable at every tenant without repeated registration. The central customer's `tenant_id` records first registration source for statistics only. Active storefront context and commerce ownership are independent. Current authentication still uses tenant-owned users; the foundation below does not claim that cutover is complete.

The existing storefront is the tenant shop. A separate global marketing/subscription/discovery interface belongs to later roadmap phases. Checkout, invoices, money and vendor workspaces remain tenant-isolated. Development migrations and seeders may be revised directly under the owner's instruction; no reset/reseed of the working database was performed for this change.

## Implemented foundation

- `users:audit-central-identity [--json]`: read-only console preflight across active, inactive and self-deleted customer identities. Excludes guest placeholders. Detects cross-store and cross-field collisions, noncanonical phone rows and missing identities. Outputs aggregate counts, never email, phone, password or tokens. No data mutation, automatic merging or global-login toggle. Exit 1 indicates data blockers; exit 0 means data checks passed, never authorization cutover approval.
- `tenant_customers`: reversible module migration, unique tenant/customer pair, private local active/block state and no credentials. Tenant ownership has Eloquent scoping plus an explicit repository predicate. The relationship service derives the tenant exclusively from TenantContextInterface, creates idempotently and preserves local restrictions. Global blocked/deleted/inactive or guest actors are rejected. This service is preparation and is not connected to login yet.
- User ORM updates reject registration-tenant reassignment. The platform-admin update request validates a changed registration store as 422 with English/Arabic copy. Existing origin remains in unchanged payloads.
- Platform-admin customer edit disables the store picker and explains its fixed value in both languages. Creation remains unchanged.

## Business-gap and integration register

| Area | Current verified risk | Required closure before global login |
|---|---|---|
| Customer identity | User still has a tenant scope; identity constraints are tenant-composite | Coordinated central model/uniqueness change; verified duplicate resolution, no silent merges |
| Signup attribution | users.tenant_id is currently required and cascade-deletes with origin tenant | Nullable attribution with safe deletion rule; preserve permitted statistics; never derive active store from origin |
| Session context | Auth, resolver and middleware derive a customer store from the user row | Explicit session/storefront context; host/header conflict checks; reject stale or mismatched scopes |
| Registration/recovery/social | Lookup and uniqueness are tenant-specific | Global proof of ownership and recovery, no email-text-only account takeover; revisit OTP/provider mapping |
| Platform admin | Admin user management is account-wide | Explicit permissioned global management; origin read-only; reports distinguish origin and customer relationships |
| Tenant dashboard | Customer CRUD changes account-wide profile/security fields | Tenant-local relationship management; prohibit merchant changes to global credentials/security; list only local relationships |
| Vendor dashboard | Vendor order resources must remain dual-scoped and redact contacts | Keep workspace approval, seller scope and contact redaction; central ID never broadens access |
| Storefront | Auth routes, token storage and user profile are the current contract | Same-account login at a second store; separate carts/receipts; phone verification for guest claims; no other-shop account data |
| Address book | Creation copies user.tenant_id and defaults are account pointers | Use current store for local addresses/defaults; explicit customer address selection, immutable purchase snapshots |
| Coupon/tracking | Some handlers read customer.tenant_id directly | Replace origin-based scope with trusted commerce context and verify wrong-store 404 |
| Imports/exports/groups | Current helpers use tenant user ownership | Tenant relationship authorization for queries, jobs, fields and group membership |
| Mode control | vendor_marketplace_enabled exists without a complete capability policy | Single server policy across publication, cart, checkout, imports/jobs and approvals; preserve servicing |
| Billing/onboarding | Subscription module is still planned | Versioned offers, separate invoice/commission flows, idempotent provisioning, recovery and explicit restrictions |
| Global site/discovery | Separate frontend does not exist | Later acquisition frontend and opt-in public projections; never a private tenant query bypass |

## Acceptance and release discipline

The current slice is infrastructure, not a production central-account release. No provider payments, mode transition or global discovery capability is enabled. Tests cover signup-origin immutability, 422 validation, relationship idempotency/uniqueness, local blocking, global restrictions, missing context, tenant scope, audit collisions, redaction and migration reversal. Existing Auth/User suites and each frontend's relevant regression checks establish the baseline. A green unchanged frontend suite does not prove a future global-login contract.

Subsequent phases must update this register, the affected dashboard contract guides, screenshots where UI changes, and the English/Arabic client docs with actual evidence. Keep unresolved requirements visible; never describe an unconnected service as an enabled customer feature.

## Development database verification

MySQL at 127.0.0.1:3306 became reachable during the work. Six pending migrations (five existing guest/phone updates plus the new relationship table) were applied successfully, without reset or reseed. The aggregate identity preflight completed: four customer accounts, zero collision groups, zero phone-normalization blockers and zero missing login identities. Authorization cutover is still false. The isolated preview SQLite audit also completed independently.

Validation: 21 foundation tests passed (53 assertions); the earlier Auth/User suite run passed 86 tests (227 assertions, including the then-current 18 foundation tests). Six tenancy architecture/scoping/financial tests passed (12,262 assertions). Frontend baseline runs passed: admin 177, tenant 85, vendor 86, storefront 2; admin edit form subsequently passed 18 tests including the new safeguard. All four app TypeScript checks passed. Admin development build and browser checks verified the disabled store field and its actual English/Arabic text; tenant customers, vendor orders and storefront shop loaded without captured console errors. These checks do not establish readiness of unimplemented phases.
