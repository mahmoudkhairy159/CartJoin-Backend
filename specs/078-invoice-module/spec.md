# Invoice Module

> **Status**: Approved
> **Spec Type**: IMPLEMENT
> **Phase**: 8 — Finance (`documentation/ecommerce-roadmap.md`)
> **Feature ID**: 078 (originally reserved as 076 in `specs/SPEC-KIT-BACKLOG.md`; `077` was claimed by `077-stancl-tenancy-adoption` in the interim, so `create-new-feature.sh` auto-assigned 078)
> **Module**: `Modules/Invoice/`

## Overview

Invoice owns the legal and tax document produced from a commercial event: the
tenant-branded, sequentially-numbered, immutable record a buyer keeps and a
tax authority audits. It transcribes Order's already-frozen totals into a
formal invoice, tracks payment/refund state as document status, and issues
credit notes for settled refunds. It unblocks any tenant that must trade in a
VAT/tax jurisdiction requiring compliant invoicing.

## Problem / Current State

`Modules/Invoice/` does not exist. Orders currently have frozen totals and a
human-readable order number, but no gapless sequential numbering, no
document-level immutability, and no way to represent a refund as a distinct
legal correction (credit note). Without this module, a tenant cannot produce
a compliant tax invoice or a legally valid credit note for a partial refund.

## Outcome

A tenant admin can view/export invoices and credit notes issued automatically
when an order is paid and when a refund settles; a buyer can download their
own invoice/credit note PDFs; a platform admin can audit numbering-sequence
integrity across tenants; a vendor admin sees only their own product lines
with buyer PII redacted.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Read-only cross-tenant oversight; number-sequence integrity reports | Cross-tenant, read-only |
| Tenant Admin | `tenant-api` | Issue (system-triggered), view, cancel, re-render, export invoices/credit notes; configure invoice settings | Own tenant |
| Vendor Admin | `vendor-api` | Read-only view of invoice lines for own products in the active tenant workspace | Dual-scoped (vendor + tenant), own lines only, buyer PII redacted |
| User (buyer) | `user-api` | View and download own invoices and credit notes | Own records only |

## User Stories

- As a **tenant admin**, I want an invoice automatically issued when an order is paid, so that I have a compliant tax document without manual work.
- As a **buyer**, I want to download a PDF invoice for my order, so that I can submit it for expense/tax purposes.
- As a **tenant admin**, I want a credit note automatically issued when a refund settles, so that the refund has a legal document, not just a ledger entry.
- As a **platform admin**, I want to see whether any tenant's invoice numbering has a gap, so that I can catch a bug before it becomes a compliance incident.
- As a **vendor admin**, I want to see the invoice lines for my own products, so that I can reconcile my sales without seeing the buyer's contact details.

## Functional Requirements

### Issuance

**REQ-078-001**: When an order's payment is captured (order transitions to paid), the system issues an invoice transcribing that order's frozen totals exactly, with no independent recalculation.
- Acceptance: An issued invoice's `subtotal`/`discount_total`/`tax_total`/`shipping_total`/`grand_total` equal the order's frozen totals to the cent.

**REQ-078-002**: Each invoice receives a number that is unique per tenant and gapless within `(tenant_id, series, period)`, even under concurrent issuance.
- Acceptance: Two orders paid at the same instant for the same tenant receive consecutive numbers with no gap and no duplicate; a concurrent issuance for a different tenant is never blocked by the first.

**REQ-078-003**: An invoice freezes a snapshot of the billed party (buyer name/address/tax id) and the issuing tenant (legal name/address/tax registration) at the moment of issue.
- Acceptance: Changing a buyer's saved address after issuance does not change any previously issued invoice's `billing_snapshot`.

**REQ-078-004**: An invoice freezes the tax rate that was actually applied at issue time.
- Acceptance: A later change to a tenant's tax rate configuration never alters an already-issued invoice's `tax_rate`.

**REQ-078-005**: Invoice line items and their translations render in the buyer's language.
- Acceptance: A buyer viewing/downloading an invoice sees product names in their locale where a translation exists, falling back to the tenant's default locale.

### Immutability & Lifecycle

**REQ-078-006**: Once issued, an invoice's lines, totals, tax rate, and snapshots never change through any API path.
- Acceptance: No endpoint accepts an update to an `issued` (or later-state) invoice's financial fields; attempting one is rejected.

**REQ-078-007**: An invoice may only be cancelled while unpaid; cancellation does not free its number.
- Acceptance: Cancelling a `paid` invoice is rejected; a cancelled invoice's number is never reused and the document remains retrievable, marked cancelled.

**REQ-078-008**: Invoice status is derived from Payment/Refund state, not set directly: `draft` → `issued` → `paid`; `paid` → `partially_credited` → `credited` as refunds settle; `issued`/`draft` → `cancelled` only while unpaid.
- Acceptance: There is no API path that transitions an invoice directly to `paid`, `credited`, or `partially_credited` without a corresponding payment capture or settled refund event.

### Credit Notes

**REQ-078-009**: Exactly one credit note is issued per settled refund, carrying that refund's per-line amount and tax split verbatim.
- Acceptance: `SUM(credit_note_items.amount + credit_note_items.tax_amount)` for a credit note equals its source refund's total amount exactly.

**REQ-078-010**: A credit note has its own gapless number sequence, separate from standard invoices, and references both the invoice it corrects and the refund that caused it.
- Acceptance: A credit note's number lives in the `credit_note` series; `credit_notes.refund_id` uniquely identifies its source refund (no two credit notes reference the same refund).

### Access & Export

**REQ-078-011**: A tenant admin can list, view, and export their own tenant's invoices and credit notes; requesting another tenant's invoice returns not-found, not forbidden.
- Acceptance: Tenant A's admin requesting Tenant B's invoice ID receives a 404-equivalent "not found," never a 403-equivalent "forbidden."

**REQ-078-012**: A buyer can view and download only their own invoices and credit notes.
- Acceptance: A buyer cannot retrieve another buyer's invoice by guessing/incrementing an ID.

**REQ-078-013**: A vendor admin sees invoice lines only for their own products within the active tenant workspace, with buyer contact details (email, phone) redacted; only buyer name and shipping address remain visible.
- Acceptance: A vendor-surface invoice-lines response never includes `email` or `phone` fields, and never includes another vendor's line items.

**REQ-078-014**: A platform admin can run a number-sequence integrity report per tenant, surfacing any gap in issued invoice numbers.
- Acceptance: Deliberately corrupting a sequence (test-only) causes the report to flag the affected tenant/series/period.

### Rendering

**REQ-078-015**: A PDF rendition of an invoice or credit note is generated asynchronously after issuance and made available for download once ready.
- Acceptance: Requesting a PDF before rendering completes returns a "not ready yet" response rather than an error; requesting after completion returns the file.

## Success Criteria

- 100% of paid orders in a tenant that requires invoicing receive an issued invoice with totals matching the order exactly.
- Invoice numbers within any single tenant/series/period are gapless and unique, verified under concurrent issuance load.
- 100% of settled refunds produce exactly one credit note with a verbatim tax split.
- Cross-tenant invoice access always returns "not found," never "forbidden," in manual and automated testing.
- A vendor admin viewing invoice lines never sees another vendor's lines or the buyer's email/phone.

## Tenant Isolation Rules

- `tenant_id` is resolved from context (authenticated claim / `X-Tenant-ID`) — never accepted from the request body.
- Cross-tenant access returns 404, not 403.
- `invoice_number` (and `credit_notes` numbering) is unique **per tenant**, not globally; each tenant is its own issuing entity.
- The number-sequence row lock is taken per `(tenant_id, series, period)` so one tenant's issuance never blocks another's.
- Vendor-surface queries are dual-scoped: `vendor_id` (derived via product ownership join) + resolved `tenant_id` + `approved` link in `tenant_vendors`.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Invoice` | Issued/draft/cancelled document transcribing an order's totals | Yes |
| `InvoiceItem` | Line snapshot including tax rate as-charged | No (scoped via parent `Invoice`) |
| `InvoiceItemTranslation` | Translated line item name/description | No (scoped via parent) |
| `CreditNote` | Corrective document for a settled refund, own number series | Yes |
| `CreditNoteItem` | Line snapshot mirroring the source refund item's amount/tax split | No (scoped via parent `CreditNote`) |
| `InvoiceNumberSequence` | `(tenant_id, series, period)` → `last_number`, row-locked on issue | Yes |

## Reference Modules

- `Refund` (`Modules/Refund`) — service/repository split, gateway-vs-manual settlement pattern, per-line tax-split precedent this module consumes directly.
- `Payment` (`Modules/Payment`) — webhook-driven state transitions; Invoice issuance hooks off the same `paid` signal.
- `Tax` (`Modules/Tax`) — snapshot-vs-live-rate distinction this module must respect (store the applied rate, never re-look-up).
- `Currency` (`Modules/Currency`) — money formatting/precision conventions (`DECIMAL(12,2)` + bcmath).

## Documentation Sources

- `documentation/modules/invoice.md` — full design, schema, endpoints, business rules, forward-compatible hooks (primary source for this spec).
- `documentation/modules/order.md`, `documentation/modules/payment.md`, `documentation/modules/refund.md`, `documentation/modules/tax.md`, `documentation/modules/currency.md`.
- `documentation/business-rules.md` (finance/tax sections).
- `documentation/api-reference.md` (Order/Payment/Refund endpoint contracts Invoice observes).
- `documentation/dependency-map.md`.
- `documentation/planning/15-tax-strategy.md`.
- `.specify/memory/constitution.md` — tenant isolation, RBAC, and engineering-rule principles override this doc on conflict.

## Edge Cases

- Two orders for the same tenant paid within the same database transaction window must still receive strictly consecutive, non-duplicate numbers (row lock, not optimistic check).
- A refund that settles for an order whose invoice was never issued (e.g., invoicing was disabled for that tenant at the time) cannot produce a credit note — is logged and surfaced to the tenant admin rather than silently dropped.
- A cancelled invoice must still be retrievable and downloadable (marked cancelled), not hidden or deleted.
- A partial refund followed by a second partial refund on the same order produces two separate credit notes, each referencing the same invoice but different refunds.
- PDF rendering failure (queue job exception) must be retryable without re-issuing the invoice or re-consuming a number.
- A tenant with invoicing not yet configured (no invoice settings) must not silently fail payment capture — issuance is skipped with a clear reason rather than orphaning the payment flow.

## Assumptions

- Invoice issuance is tenant-optional at launch: a tenant can operate without invoicing turned on (order flow is not blocked on Invoice module availability). This mirrors the doc's framing of Invoice as P2 — "not required for checkout."
- The buyer's document language is the buyer's stored locale from `User`, falling back to the tenant's default locale.
- `series` values at launch are `standard` (invoices) and `credit_note` (credit notes); `proforma` is reserved in the enum but not exposed via any endpoint yet, per the doc's deferred scope.
- Due date (`due_at`) is populated but has no enforcement/dunning behavior in this iteration — reserved for future use.
- Vendor PII redaction rule (name + shipping address only) mirrors the existing rule already implemented in Order (050)/Refund (052) vendor surfaces — reused verbatim, not redesigned.

## Dependencies

- **Requires**: `Order` (050), `Payment` (051), `Refund` (052), `Tax` (054), `Currency` (056), `Tenant`, `Core` — all present in `Modules/` with the forward-compatible hooks this design depends on (`orders.paid_at`, `refund_items.tax_amount`, `payments.refunded_amount`/`refunded_at`).
- **Enables**: `Reports` (064) invoice/tax reporting; `Subscription` (planned) reuse of the polymorphic `invoiceable`; `SettlementPayout` (058) self-billed statements reusing the numbering machinery.

## Out of Scope

- Installment invoices (`installment_number`, `installment_due_date`, mark-as-paid).
- Per-line six-state status mirroring the header status (derived instead from `order_items.refunded_amount`/`refunded_qty`).
- Invoice/invoice-line Excel exports (reuse the existing queued-export convention later; not designed here).
- Proforma invoices and dunning/aging workflows (the `series` column and `due_at` exist so neither needs a schema change later, but no behavior is built now).
- Self-billed vendor settlement statements (belongs to `SettlementPayout`, 058).

## Clarifications

> Populated by `/speckit.clarify`. Do not plan until ambiguities here are resolved.

_(none yet)_
