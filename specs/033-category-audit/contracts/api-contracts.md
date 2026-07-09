# API Contract Deltas: Category Module — Compliance Audit

## Admin surface (`api/admin/v1/category/categories`)

| Route name | Before | After |
|---|---|---|
| `POST /category/categories`, `PUT /category/categories/{id}` | `parent_id` accepted from any tenant; no depth limit | `parent_id` must belong to the same tenant; nesting depth capped at 5 — both violations return 422 |
| `GET /category/categories/list-dropdown` | Backed by `getAll()` (full filter/pagination pipeline) | Backed by fixed `listForDropdown()` (lightweight id+name list, `translations` eager-loaded) |

## Tenant surface (`api/tenant/v1/category/categories`)

| Route name | Before | After |
|---|---|---|
| `POST /category/categories`, `PUT /category/categories/{id}` | No depth limit | Nesting depth capped at 5 — 422 if exceeded |
| `GET /category/categories/{id}`, `PATCH .../toggle-is-active` | Manual per-controller tenant check | Delegates to centralized repository tenant scoping (same 404-not-403 outcome, no observable change) |
| `GET /category/categories/list-dropdown` | Backed by `getAll()` | Backed by fixed `listForDropdown()` |

## Vendor surface (`api/vendor/v1/category/categories`)

| Route name | Before | After |
|---|---|---|
| `GET /category/categories/{id}` | Manual per-controller tenant check | Delegates to centralized repository tenant scoping — no observable change |

## User surface (`api/user/v1/category/categories`)

| Route name | Before | After |
|---|---|---|
| `GET /category/categories/{id}` | Manual per-controller tenant check | Delegates to centralized repository tenant scoping — no observable change |

## Response shape

No response field changes on any surface — `BaseCategoryResource` extraction (REQ-033-004) is a pure internal refactor; JSON output is byte-identical for existing fields.
