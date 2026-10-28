# 080 — Gift-card platform reconciliation: optional tenant filter (admin)

## Why

The admin dashboard's gift-card reconciliation screen offers a tenant scope
picker (its siblings — loyalty reconciliation, audit logs, dashboard — all
scope by tenant), but `GET /api/admin/v1/gift-card-reconciliation` ignores
every query parameter and always returns the cross-tenant table. The frontend
therefore renders an in-memory select that filters client-side, inconsistent
with the rest of the platform-admin surfaces.

## Requirement

- `GET /api/admin/v1/gift-card-reconciliation?tenantId=<id>` returns the same
  reconciliation row shape, restricted to that tenant.
- Without the parameter the response is byte-identical to today (all tenants
  that own at least one gift card).
- `tenantId` is validated (`nullable|integer|exists:tenants,id` → standard 422
  envelope); an unknown tenant can never 500.
- Permission unchanged: `gift-cards.reconcile`.

## Contract

Query param `tenantId` (optional). Response envelope and row shape unchanged.
This follows the sanctioned admin `?tenantId=` query-filter convention (the
platform admin is unscoped; query-param scoping is the documented exception —
see `documentation/multitenancy.md` and the existing `?tenantId=` filters on
dashboard/storefront endpoints).

## Tasks

- [x] `GiftCardServiceInterface::platformReconciliation(?int $tenantId = null)`
- [x] `GiftCardService::platformReconciliation` filters the distinct tenant set
- [x] `Admin\GiftCardController::reconciliation` validates `tenantId` and passes it
- [x] Feature test: unfiltered response unchanged; filtered response single-tenant;
      invalid tenantId → 422; unknown tenantId → 422

## Process note

Deliberate proportionality deviation: this is a single optional query parameter
on an existing, already-audited endpoint, requested by an approved frontend
feature (admin dashboard gift-card reconciliation picker). A compact spec is
recorded here instead of the full five-artifact pipeline; `/speckit.implement`
was explicitly authorized by the repository owner for backend work needed by
the dashboard.
