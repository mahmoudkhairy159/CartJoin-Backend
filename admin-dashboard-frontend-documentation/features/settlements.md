# Settlements & Payouts — Finance

Platform-admin reconciliation surface over vendor settlements and payouts: two paginated lists
plus the **only finance write actions on this dashboard** — hold and release a payout. Verified
against source 2026-09-04.

## Backend contract (verified against source)

`Modules/SettlementPayout/routes/admin-api.php` — four routes; `auth:admin-api` on the group
(`admin-api.php:20`), permissions in the controller constructors:

| Verb | Path | Permission | Purpose |
|---|---|---|---|
| GET  | `/api/admin/v1/settlements`            | `settlements.show-all`  | Cross-tenant settlement list |
| GET  | `/api/admin/v1/payouts`                | `payouts.reconcile`     | Cross-tenant payout list |
| POST | `/api/admin/v1/payouts/{payout}/hold`  | `payouts.hold`          | Hold a pending/processing payout |
| POST | `/api/admin/v1/payouts/{payout}/release` | `payouts.hold`        | Release a held payout |

- **No show endpoints on either resource** — the list row is all the data there is (no detail
  route; expand-in-place or drawer only, as in `loyalty.md`).
- `per_page` is read explicitly, default 15, no cap. Filters forwarded as the raw query bag into
  EloquentFilter classes.
- ACL (`config/acl.php`): `settlements.show-all`, `payouts.show-all` (**registered but unused by
  any admin route** — the payout list actually requires `payouts.reconcile`), `payouts.reconcile`,
  `payouts.hold`. Gate each screen by the key its route really checks.

## ⚠ Third pagination envelope — `meta{}`, not `pagination{}`

`PayoutCollection` and `SettlementCollection` wrap lists as
`{ data: [...], meta: { current_page, last_page, per_page, total } }` — **no `from`/`to`, and the
key is `meta`, not `pagination`**. `ApiClient`'s normalizer (plan §6.1/C1) knows `data.data[]` and
`data.items[]`; add the `meta` shape to `toPaginated()` or this feature silently renders zero rows
from a 200 response.

## Response shapes

`SettlementResource`: `id`, `tenant_id`, `vendor_id`, `currency_id`, `settlement_number`,
`period_start`, `period_end`, **money as strings** — `gross_amount`, `commission_amount`,
`net_amount`, `carry_forward_amount` — `status` (int) + `status_label` (localized), 
`calculation_hash`, lifecycle timestamps (`closed_at`, `approved_at`, `disputed_at`, `paid_at`),
`approval_note`, `dispute_reason`, `failure_reason`. The eager-loaded `lines[]` are **not
serialized** — no line-item view is possible from this payload (flag if finance needs it).

`PayoutResource`: `id`, `tenant_id`, `vendor_id`, `settlement_id`, `payout_number`,
`vendor_payout_account_id`, `currency_id`, **`destination_snapshot`** — a pre-masked object
(`{provider, holder: '****', reference: masked}`); never renders full account data — `amount`
(money string), `provider`, `transfer_reference`, `proof_reference`, `note`, `status` (int) +
`status_label`, `failure_code`/`failure_reason`, `hold_reason`, lifecycle timestamps
(`processing_at`, `transferred_at`, `paid_at`, `held_at`, `failed_at`, `cancelled_at`).

Enums (int-backed): `SettlementStatus` 1 generating, 2 closed, 3 approved, 4 payout_pending,
5 paid, 6 disputed, 7 failed. `PayoutStatus` 1 pending, 2 processing, 3 held, 4 paid, 5 failed,
6 cancelled.

## Filters

`SettlementFilter`: `search` (tenant name/code), `status`, `tenantId`, `vendorId`, `currencyId`,
`settlementNumber`, `periodFrom`, `periodTo`, `dateRange[2]`.
`PayoutFilter`: `search`, `status`, `tenantId`, `vendorId`, `settlementId`, `currencyId`,
`payoutNumber`, `transferReference`, **`staleProcessing`** (int hours — payouts stuck in
`processing`), **`paidMissingEvidence`** (paid payouts with no transfer reference), `amountRange`,
`dateRange`. The last two are audit queries — expose them as preset "data-quality" toggles, not
buried filter fields.

## Hold / release — the write path

- `POST /payouts/{payout}/hold` — body `{ reason }` required, 3–2000 chars
  (`HoldPayoutRequest`). Guard: payout must exist (any tenant, else **404**) and be `pending`
  or `processing`, else `InvalidPayoutTransitionException` → **409**. Audit: `held_by` morph +
  `PayoutEvent` with generated idempotency key.
- `POST /payouts/{payout}/release` — **no body**. Guard: status must be `held`, else **409**;
  unknown id → 404. Returns the payout to `pending`.
- Domain exceptions render as `{success:false, message, statusCode, errors:{errorCode:[msg]}}`
  with transition errors at **409** — add a 409 row to the shared error policy table
  (plan §4.5): toast the server message and refresh the row's status.
- There is **no approve/reject/dispute** on admin — those are tenant actions. The platform can
  only pause (hold) and unpause (release) a payout in flight.

## Constraints

1. Hold/release target payouts **cross-tenant** (`findAny()`, unscoped) — the confirm dialog must
   show tenant + vendor + amount so an operator cannot pause the wrong tenant's money.
2. `?tenantId=`/`?vendorId=` are filters, never headers; `X-Tenant-ID` is never sent.
3. `status` values are ints; render via generated enums + `status_label` text.
4. `destination_snapshot` is already masked server-side — never request or render unmasked
   account data; there is no unmask endpoint.
5. `payouts.show-all` is dead in the admin ACL — the list gate is `payouts.reconcile`; wire the
   nav check to what the server enforces.
6. Statement/PDF printing stays tenant-surface; no export route exists here (exports are
   tenant-only via `ExportSettlementStatementJob`).
