# Phase 1 Data Model: Invoice Module

Source of truth for column-level detail: `documentation/modules/invoice.md`
§6. This file adds the one table the design doc named in its endpoint list
(`GET|PUT /invoice-settings`) but never schema'd: `invoice_settings`.

## `invoices`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascade |
| `invoice_number` | varchar(100) | unique per `(tenant_id, invoice_number)`; gapless within `(tenant_id, series, period)` |
| `series` | varchar(20) | default `standard` |
| `invoiceable_type` / `invoiceable_id` | varchar / bigint unsigned | polymorphic; `order` today |
| `user_id` | bigint unsigned nullable | billed party |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `subtotal`, `discount_total`, `tax_total`, `shipping_total`, `grand_total` | decimal(12,2) | transcribed verbatim from `orders` |
| `tax_rate` | decimal(5,2) | snapshot |
| `billing_snapshot` | json | frozen buyer name/address/tax id |
| `issuer_snapshot` | json | frozen tenant legal name/address/tax registration |
| `status` | tinyInteger (backed enum `InvoiceStatus`) | draft=1, issued=2, paid=3, partially_paid=4, cancelled=5, credited=6, partially_credited=7 |
| `issued_at`, `due_at`, `paid_at` | timestamp nullable | |
| `pdf_path` | varchar nullable | set once `RenderInvoicePdfJob` completes |
| `created_at`, `updated_at` | timestamp | |

Indexes: `(tenant_id, status)`, `(tenant_id, issued_at)`,
`(invoiceable_type, invoiceable_id)`, `(tenant_id, user_id)`.
Unique: `(tenant_id, invoice_number)`.

## `invoice_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `invoice_id` | bigint unsigned | FK → `invoices`, cascade |
| `order_item_id` | bigint unsigned nullable | FK → `order_items`, set null (traceability only, never re-queried for totals) |
| `product_id` | bigint unsigned nullable | FK → `products`, set null — needed for vendor-surface line ownership join |
| `vendor_id` | bigint unsigned nullable | denormalized at issue time from the product, so vendor scoping never re-joins through a possibly-changed product owner later |
| `sku` | varchar(100) | snapshot |
| `quantity` | unsigned integer | |
| `unit_price`, `line_subtotal`, `discount_amount`, `tax_amount`, `line_total` | decimal(12,2) | transcribed from `order_items` |
| `tax_rate` | decimal(5,2) | as-charged snapshot |
| `created_at`, `updated_at` | timestamp | |

Indexes: `(invoice_id)`, `(vendor_id)`.

## `invoice_item_translations`

Standard `astrotomic/laravel-translatable` shape:

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `invoice_item_id` | bigint unsigned | FK → `invoice_items`, cascade |
| `locale` | varchar(10) | |
| `name` | varchar(255) | product name as displayed on the document |
| `description` | text nullable | |

Unique: `(invoice_item_id, locale)`.

## `credit_notes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascade |
| `credit_note_number` | varchar(100) | unique per `(tenant_id, credit_note_number)`; series = `credit_note` |
| `invoice_id` | bigint unsigned | FK → `invoices`, restrict — the document being corrected |
| `refund_id` | bigint unsigned | FK → `refunds`, restrict; **unique** — one credit note per refund |
| `subtotal`, `tax_total`, `grand_total` | decimal(12,2) | = `SUM(credit_note_items.amount + tax_amount)` |
| `issued_at` | timestamp | |
| `pdf_path` | varchar nullable | |
| `created_at`, `updated_at` | timestamp | |

Indexes: `(tenant_id, issued_at)`, `(invoice_id)`.
Unique: `(tenant_id, credit_note_number)`, `(refund_id)`.

## `credit_note_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `credit_note_id` | bigint unsigned | FK → `credit_notes`, cascade |
| `invoice_item_id` | bigint unsigned nullable | FK → `invoice_items`, set null |
| `refund_item_id` | bigint unsigned | FK → `refund_items`, restrict — source of the split |
| `quantity` | unsigned integer | |
| `amount` | decimal(12,2) | verbatim from `refund_items.amount` |
| `tax_amount` | decimal(12,2) | verbatim from `refund_items.tax_amount` |
| `created_at`, `updated_at` | timestamp | |

Indexes: `(credit_note_id)`.

## `invoice_number_sequences`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascade |
| `series` | varchar(20) | `standard`, `credit_note` |
| `period` | char(6) | `YYYYMM`, or fixed sentinel `000000` for a never-resetting sequence |
| `last_number` | unsigned integer default 0 | row-locked on issue |
| `created_at`, `updated_at` | timestamp | |

Unique: `(tenant_id, series, period)`.

## `invoice_settings` (new — not in the original design doc's table list, but required by its own §10 endpoint `GET|PUT /invoice-settings`)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `tenant_id` | bigint unsigned | FK → `tenants`, cascade; **unique** — one settings row per tenant |
| `is_enabled` | tinyInteger default 1 | whether Invoice issuance runs for this tenant at all (spec Assumptions: invoicing is tenant-optional) |
| `numbering_reset` | tinyInteger (backed enum: `never`=1, `yearly`=2, `monthly`=3) default 3 | drives what `period` value `InvoiceNumberGenerator` computes |
| `due_days` | unsigned smallInteger nullable | reserved for future dunning use (out of scope for behavior, per spec) |
| `legal_name`, `tax_registration_number`, `billing_address` | varchar/varchar/json nullable | feeds `issuer_snapshot` at issue time |
| `footer_terms` | text nullable | printed on the PDF |
| `logo_path` | varchar nullable | |
| `created_at`, `updated_at` | timestamp | |

Unique: `(tenant_id)`.

## Enums

### `InvoiceStatus` (int-backed)

`draft`=1, `issued`=2, `paid`=3, `partially_paid`=4, `cancelled`=5,
`credited`=6, `partially_credited`=7. Standard helper set
(`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).

Transitions (enforced in `InvoiceService`, never by direct status write from
a controller):

```
draft --issue()--> issued --payment captured--> paid
                     |                            |
                     |                            +--partial refund settled--> partially_credited --full refund settled--> credited
                     +--cancel() (unpaid only)--> cancelled
```

### `InvoiceSeries` (string-backed)

`standard`=`standard`, `credit_note`=`credit_note`, `proforma`=`proforma`
(reserved, not exposed by any endpoint per spec Out of Scope).

### `InvoiceNumberingReset` (int-backed, `invoice_settings.numbering_reset`)

`never`=1, `yearly`=2, `monthly`=3.

## Relationships

```
Tenant 1---* Invoice 1---* InvoiceItem 1---* InvoiceItemTranslation
Tenant 1---* CreditNote 1---* CreditNoteItem
Tenant 1---* InvoiceNumberSequence
Tenant 1---1 InvoiceSetting
Invoice 1---* CreditNote (via credit_notes.invoice_id)
Refund  1---1 CreditNote (via credit_notes.refund_id, unique)
Order (invoiceable) 1---1 Invoice (per order; future invoiceable types add more)
```

## Validation Rules (from spec Functional Requirements)

- `Invoice::issue()` refuses to run if the parent order's totals are not
  frozen/final (REQ-078-001).
- `Invoice` financial columns (`subtotal`..`grand_total`, `tax_rate`,
  `billing_snapshot`, `issuer_snapshot`) are immutable once `status !=
  draft` — enforced at the Service layer, not just by omission from
  FormRequests (REQ-078-006).
- `InvoiceService::cancel()` throws if `status` is not in `{draft, issued}`
  (REQ-078-007).
- `CreditNoteService::issueForRefund()` is idempotent per `refund_id` — a
  second call for the same refund is a no-op returning the existing credit
  note, enforced by the `credit_notes.refund_id` unique constraint plus a
  pre-check (REQ-078-009, REQ-078-010).
