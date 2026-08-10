# Octane Tenant-State Checklist

Production uses long-lived RoadRunner workers. The following state must be reset
after every request and every unit of work.

| State | Owner | Establishment | Reset point |
|---|---|---|---|
| Package tenant + `initialized` flag | `Stancl\Tenancy\Tenancy` | `TenantContext::initialize()` | `TenantContext::end()`, `EndTenancyAfterResponse::{handle,terminate}`, and `config/octane.php` flush |
| Canonical tenant/surface/origin | scoped `TenantContext` | request middleware, job middleware, explicit admin act-as | `TenantContext::end()` in `finally`; scoped binding reset by Octane request lifecycle |
| Request log context | Laravel logger | `InitializeCurrentTenant` | logger context lifecycle / next request replacement |
| Vendor workspace attributes | HTTP request | `ResolveVendorTenantMiddleware` | request object disposal |
| Route-bound scoped models | HTTP request | `SubstituteBindings` after tenant initialization | request object disposal |
| Job tenant log context | queue worker | `InitializeTenancyForJob` | next job context replacement; tenant context always ends in `run()` finally |
| Eloquent global scope state | model query builder | query construction reads package state | builder disposal plus package state reset |
| Tenant internal scratch data | module `Tenant` instance | package/context lifecycle | tenant instance and scoped context disposal |

Production enablement is blocked until the same-worker exception test and the
alternating soak test pass in the RoadRunner-shaped environment.
