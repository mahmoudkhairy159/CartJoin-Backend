# Phase 1 Contracts: Invoice Module Endpoints

Envelope for every response: `{data, success, statusCode, message}` via
`ApiResponseTrait`. Auth: `Authorization: Bearer <jwt>` on the surface's
guard. Tenant context: resolved automatically for `tenant-api`/`user-api`
from the authenticated principal; `vendor-api` additionally requires
`X-Tenant-ID` to select the active tenant workspace.

## Admin — `/api/admin/v1/` (guard: `admin-api`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/invoices` | `invoices.show` | Cross-tenant, read-only, paginated, filterable by `tenant_id`, `status`, date range |
| GET | `/invoices/{invoice}` | `invoices.show` | Cross-tenant read; 404 if id doesn't exist (no tenant scoping to hide behind here — admin is cross-tenant by design) |
| GET | `/invoice-sequences/integrity` | `invoices.export` | Per-tenant gap report: `{tenant_id, series, period, last_number, expected_count, gap: bool}[]` |

## Tenant — `/api/tenant/v1/` (guard: `tenant-api`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/invoices` | `invoices.show` | List own tenant's invoices; filters: `status`, `issued_at` range, `invoiceable_type` |
| GET | `/invoices/{invoice}` | `invoices.show` | Own-tenant only; 404 (not 403) if the invoice belongs to another tenant |
| POST | `/invoices/{invoice}/cancel` | `invoices.cancel` | Body: `{reason: string}`; 422 if `status` not in `{draft, issued}` |
| GET | `/invoices/{invoice}/pdf` | `invoices.show` | 200 + file if `pdf_path` set; 202 `{message: "rendering"}` if not yet ready |
| GET | `/invoices/export` | `invoices.export` | Dispatches `ExportInvoicesJob`, returns job/export id |
| GET | `/credit-notes` | `credit-notes.show` | List own tenant's credit notes; filter by `invoice_id`, date range |
| GET | `/credit-notes/{creditNote}` | `credit-notes.show` | Own-tenant only; 404 if cross-tenant |
| GET | `/invoice-settings` | `invoice-settings.manage` | Current tenant's `InvoiceSetting` row (auto-created with defaults on first read if absent) |
| PUT | `/invoice-settings` | `invoice-settings.manage` | Update `is_enabled`, `numbering_reset`, `due_days`, `legal_name`, `tax_registration_number`, `billing_address`, `footer_terms`, `logo_path` |

## Vendor — `/api/vendor/v1/` (guard: `vendor-api`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/invoices` | `invoices.show` | Own product lines only, dual-scoped (`vendor_id` + active tenant + `approved` link); response omits buyer `email`/`phone`, includes buyer name + shipping address only |

## User — `/api/user/v1/` (guard: `user-api`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/invoices` | authenticated | Own invoices only (`invoices.user_id = auth.id`) |
| GET | `/invoices/{invoice}/pdf` | authenticated | Own invoice only; 404 if not owner; 202 if not yet rendered |
| GET | `/credit-notes` | authenticated | Own credit notes only (via owning invoice's `user_id`) |

## Detail and download reads

Invoice and credit-note detail endpoints select their own relationships through the module repositories. Buyer invoice history and detail restrict linked orders to the buyer and store. Detail also includes delivery addresses and payments from that store. Tenant staff see the buyer name on invoice detail. Credit-note detail includes the credited lines. Vendor detail keeps the vendor-specific selection and omits payment history. Downloads and cancellation checks use separate lookups to avoid fetching the full order graph.

## Error contract (all surfaces)

| Scenario | Status | Body shape |
|---|---|---|
| Cross-tenant / not-owner access | 404 | `{success:false, statusCode:404, message:"Invoice not found", data:null}` |
| Cancel a paid/credited invoice | 422 | `{success:false, statusCode:422, errors:{status:["..."]}, message:"...", data:null}` |
| PDF not yet rendered | 202 or 200 with `{status:"pending"}` | implementation picks one convention consistently across both `/invoices/{id}/pdf` routes |
| Missing permission | 403 | standard `permission:`/`tenantPermission:` middleware response |
| No auth token | 401 | standard guard response |
