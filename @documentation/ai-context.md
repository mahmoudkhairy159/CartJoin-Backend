# AI Context

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## System Direction

Treat this repository as a Laravel Multitenancy E-Commerce foundation using a single shared database. The codebase was cloned from a transport/fleet operations platform, so AI agents must separate reusable infrastructure from inherited transport-specific logic.

New feature work should align with e-commerce: products, categories, customers, carts, orders, inventory, coupons, payments, shipping, vendors, reports, tenant administration, notifications, and shared platform services.

## Safe Context To Reuse

| Area | How to use it for commerce |
| --- | --- |
| Admin | Platform operator auth, role, permission, import, export, and CRUD patterns |
| Tenant | Tenant organization and tenant-admin boundaries |
| User | Starting point for customer account behavior after passenger fields are removed |
| Area | Location hierarchy for addresses, shipping zones, and tax regions |
| Notification | Order, account, stock, payment, and tenant announcement notifications |
| Core | Config, support tickets, contact messages, uploads, imports, exports, tags, colors, queue/cache patterns |
| Shared traits | ApiResponseTrait response format and common controller/service conventions |

## Do Not Treat As Active Commerce Domain

- Driver accounts, driver licenses, driver sessions, and driver APIs.
- Vehicle brands/models/types, fleet vehicles, vehicle availability, and vehicle assignments.
- HR leave, resignation, and payslip flows tied to drivers.
- Maintenance routes, fuel/gas stations, car washes, service centers, emergencies, and route maintenance.
- Trip, route shift, TenantRoute, reroute, dispatching, and passenger-route concepts.

## Important Existing Entities

| Entity | Current purpose | E-commerce action |
| --- | --- | --- |
| Tenant | Organization/customer boundary | Keep |
| TenantAdmin | Tenant-side operator | Keep |
| Admin | Back-office operator | Keep |
| User | Passenger/end-user account | Refactor to Customer/Account |
| TenantContract | Contract boundary under tenant | Requires Manual Review; refactor to plan/subscription/agreement if needed |
| Area | Country/state/city lookup data | Keep |
| Notification | Message/topic/subscription/token data | Keep and retarget |
| Driver | Transport actor | Legacy |
| Vehicle | Fleet asset | Legacy |

## Development Rules For Future Commerce Features

- Prefer new modules for commerce capabilities rather than extending transport modules.
- Keep tenant-owned tables tenant-scoped and indexed.
- Preserve admin-api, tenant-api, and user-api guards unless a new actor is explicitly designed.
- Add permissions to config/acl.php and config/tenant_acl.php for admin and tenant surfaces.
- Validate tenant ownership in FormRequests or services before reads and writes.
- Use Resources for API output and ApiResponseTrait for response envelopes.
- Store large work in jobs using IDs, especially imports, exports, notifications, payment webhooks, and inventory sync.

## Common Pitfalls

- TenantContract and ContractAdditionalRequest model files remain absent while services/controllers still reference them. Requires Manual Review.
- Reports is enabled but absent on disk.
- driver-api is used but not configured and belongs to legacy cleanup.
- Trip and TenantRoute references are unresolved legacy transport dependencies.
- Do not rename transport concepts into commerce names without redesigning the schema and permissions.
