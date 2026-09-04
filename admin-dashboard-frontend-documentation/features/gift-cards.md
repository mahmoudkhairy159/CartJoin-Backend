# Gift Cards — Finance (read-only aggregates)

Three flat, non-paginated GETs: a per-tenant/currency liability overview, a per-card
reconciliation report, and a two-number security-alert summary. No record lists, no mutations.
Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/GiftCard/routes/admin-api.php` — permissions at **route level**; the controller has no
middleware of its own and takes **no request object at all** (three zero-argument methods):

| Verb | Path | Permission | Returns |
|---|---|---|---|
| GET | `/api/admin/v1/gift-card-overview`       | `gift-cards.show`             | array of per-tenant/currency liability rows |
| GET | `/api/admin/v1/gift-card-reconciliation` | `gift-cards.reconcile`        | array of per-card reconciliation rows |
| GET | `/api/admin/v1/gift-card-security-alerts`| `gift-cards.security-monitor` | `{ quarantined_cards, raw_code_fields_pending_cleanup }` |

ACL (`config/acl.php`): exactly those three keys. **No query params on any endpoint** — no
`tenantId`, no filters, no pagination, no export. The tenant-wide card list, issuing,
suspension and adjustments are tenant-surface only.

## Response shapes — raw arrays, no Resources

- **overview[]** — raw query-builder rows: `{ tenant_id, currency_id, cards, liability }`.
  `cards` is a COUNT int; `liability` is `SUM(current_balance)` — treat it as a **money string**
  (the query sums the decimal column directly; do not `parseFloat`, and resolve currency
  display from the cached currencies dropdown since `currency_id` is bare).
- **reconciliation[]** — hand-built rows per card:
  `{ tenant_id, public_id, masked_code, currency_id, cached_balance, ledger_balance,
  active_reserved, redeemed_ledger, redeemed_allocated, restored_ledger, restored_allocated,
  differences: string[] }`. All balance fields are 2dp money strings. `differences` carries
  machine codes: `cached_balance_diverges_from_ledger`,
  `active_reservations_exceed_balance`, `redemption_ledger_diverges_from_order_allocation`,
  `restoration_ledger_diverges_from_order_allocation`. A card with an empty `differences[]` is
  healthy — filter or group by that.
- **security-alerts** — flat object: `quarantined_cards` (int) and
  `raw_code_fields_pending_cleanup` (bool). Not an alert *list* — there is no per-alert record
  on this surface; the numbers are the alert.

`GiftCardStatus` exists (int: 1 pending_payment … 7 suspended) but **no enum value is serialized
on this surface** — don't import it here expecting labels.

## Constraints

1. All three responses are flat arrays/objects — the C1 `Paginated<T>` machinery, `data-table`
   server paging, and filter-bar do not apply. Client-side sort only.
2. `masked_code` is all you ever get — there is no reveal endpoint, by design.
3. Reconciliation rows are per **card** across all tenants in one response; a tenant picker is a
   client-side filter over the returned array, not a query param.
4. `?tenant_id=` does not exist here (unlike Wallet's overview) — do not render a server-driven
   tenant filter.
5. `documentation/modules/gift-card.md:118-126` agrees exactly (three routes, three keys,
   read-only) — no drift.
