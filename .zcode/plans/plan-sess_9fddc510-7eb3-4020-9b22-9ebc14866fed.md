# Admin Dashboard — Readability Refactor Plan

## Context

Many admin-dashboard links render only `#<id>` (e.g. commissions list shows `#7` for a vendor), forcing users to guess entities. A full audit found **~35 true raw-ID-only links** plus heavy duplication: `emptyValue()` re-implemented in 39 components, `tenantName()` wrappers in 38, two competing detail-body idioms (21 pages hand-roll fact grids vs 21 using `app-info-card`), and two settlement dialogs building HTML strings in TS. Goal: every ID-bearing link shows a **readable name + muted `#id`**, defined once; detail pages unified on the **info-card skeleton** (user's choice); backend enrichment is minimal, additive, display-only, eager-loaded.

Repos: frontend `CartJoin-Admin-Dashboard-Frontend` (Angular 22, standalone/zoneless/OnPush/signals, Vitest); backend `CartJoin-Backend` (task-authorized additive display-only changes; spec-kit pipeline not run per explicit task instruction — changes confined to resources/eager loads).

## The name+ID pattern (defined ONCE — Phase A, before any screen)

1. **New `shared/components/entity-label/`** (`app-entity-label`, OnPush, signal inputs): inputs `name: string|null|undefined`, `id: number|null|undefined`. Renders name (primary) + muted `<bdi dir="ltr">#id</bdi>` (secondary, token-styled once, e.g. `--appMutedTextColor`); empty name → plain muted `#id`. No anchor — usable inside links, fact rows, info-cards, dialogs. + Vitest spec.
2. **Extend `entity-link`** (`entity-link.component.ts`): optional `name` input — when set, renders `app-entity-label` inside its permission-gated anchor instead of projected content; keeps `ng-content` branch. `<app-entity-link type="vendor" [id]="row.vendor_id" [name]="row.vendor_name">` becomes the one-liner pattern. Update spec.
3. **Extend `data-table`**: new column field `referenceName?: (row) => string|null` — desktop + mobile branches pass it as `[name]` to the wrapping `app-entity-link` (data-table.component.ts:158, 215). Screens delete stale projected `appDataTableCell` raw-ID templates and just declare `reference` + `referenceName`. Update spec.
4. **New `shared/pipes/empty-value.pipe.ts`** (`| emptyValue`): `null/undefined/'' → '—'` (translated via existing i18n keys where applicable). Deletes 39 duplicated methods. + spec.
5. **Tenant name helper**: extract the exact wrapper duplicated 38× into `shared/utils/tenant-lookup.ts` (e.g. `tenantNameOf(row)` or an injectable pipe following how the existing sync `nameFor` calls work with the revision signal) and migrate touched screens; leave untouched screens' wrappers unless cheap.
6. **New `shared/components/actor-reference/`** (`app-actor-reference`): created_by/updated_by block — entity-link + name + muted `#id` meta, reusing `shared/utils/actor-label.ts`. Replaces the near-identical blocks in user-detail/tenant-admin-detail (+ audit pages where touched). + spec.
7. **New `shared/components/status-timeline/`** (`app-status-timeline`): vertical token-styled timeline (status chip, timestamp via shared date pipe, actor) for status_history data on returns/refunds/payments/orders/shipments/commissions detail pages. + spec.
8. **`entity-destinations.ts`**: add `user-group` destination (route exists in user-groups feature) → deletes price-list-detail's hand-rolled permission-reproducing `routerLink` anchor (lines 97–113).
9. **New shared `tenant-binding-list` component**: consolidates the triplicated card lists `vendors/components/vendor-tenants-summary`, `shipping-providers/components/shipping-provider-tenants-summary`, `tenants/components/tenant-owners-summary` (same card + dl + entity-link structure). + spec.

Design tokens only (`styles/_tokens.scss`), no hardcoded colors; verified in dark mode + RTL (logical properties, `bdi` isolation per existing idiom).

## Backend batch (CartJoin-Backend — one coherent, additive, display-only set)

Fields added via `whenLoaded()` so only eager-loaded surfaces change shape; vendor/tenant/product names are translatable → load whole relation or `.translations` (never column-project). No new endpoints, no behavior/permission changes, tenant predicates untouched.

| Module — admin controller | Change | New resource fields |
|---|---|---|
| Commission `Admin\CommissionController::index/show` | add `with('vendor.translations','order:id,order_number','orderItem')` | `order_number` (+ order-item snapshot label) on `OrderItemCommissionResource` (`vendor_name` already exists) |
| Commission `CommissionByVendorQuery` | join/map vendor names into report rows | `vendor_name` |
| Commission `Admin\CommissionAdjustmentController::index` | add `with('vendor.translations')` | none (`vendor_name` exists) |
| Shipping `Admin\ShipmentController::indexWith` | add `order:id,order_number` | none (`order` embed exists) |
| SettlementPayout `Admin\SettlementController::index` (`listAllSettlements`) | add `'vendor'` to `$with` | `vendor_name` on `Admin SettlementResource` |
| SettlementPayout `Admin\PayoutController::index` (+hold/release) | add `'vendor','settlement:id,settlement_number'` to `$with` | `vendor_name`, `settlement_number` on `PayoutResource` |
| OrderReturn `ReturnRequestRepository::listGlobal` | add eager loads `tenant`, `order:id,order_number`, `vendor.translations` | none — resource already `whenLoaded`-complete |
| PriceList `Admin\PriceListController::showWith` | new `PriceListItem::variant()` belongsTo + `'items.variant.translations'` | `variant_name`/`variant_sku` on `PriceListItemResource` |
| Webhook `AdminWebhookDeliveryResource` | none needed (webhook already eager-loaded in `queryForAdmin`) | `webhook_url` |
| Loyalty `Admin\LoyaltyController` (reconciliation queue/preview, riskAlerts) | map tenant names into rows; risk alerts gain order lookup | `tenant_name`; risk alerts + `order_number` |
| User `Admin\UserController` | override `showWith()` adding `createdBy,updatedBy` (BaseController default is `['tenant']`) | none — resource fields exist behind `whenLoaded` |
| ShippingProvider `Admin\ShippingProviderController::showWith` | nest `shipment.order` inside labels/rateQuotes (limit 10, bounded) | `order_number` on label/quote rows |
| Review admin show | eager load `product`/`user` | `product_name`, `user_name` whenLoaded |
| Coupon admin show | map restriction id arrays → `restricted_products`/`restricted_categories` `[{id,name}]` (2 bounded queries, detail only) | those two fields |

After backend edits: `./vendor/bin/pint` on changed files; **run targeted backend feature tests** for touched modules (user-approved). Then **checkpoint: ask user to refresh the in-repo read-only backend checkout**, run `npm run gen:types`, `npm run gen:types:check`; hand-update the hand-curated domain models (`src/app/domain/models/*.ts`) with the new fields (gen:types only covers enums/permission keys).

## Screen passes (Phase C — order per §7, each self-contained)

Fix classes: **F1** payload name ignored → render it; **F2** shared lookup (VendorLookup/CurrencyLookup/tenant-lookup — one cached request per entity type per page); **F3** backend field (above); **F4** id is canonical → documented compliant fallback; **F5** duplication extraction.

1. **commissions** — list `vendor_id`+`order_id` (F2 VendorLookup + F3 order_number), adjustment `vendor_id` (F2), reports `vendor_id` (F3 vendor_name), detail vendor/order/order-item (F2/F3); delete stale "no vendor object" comment (Constraint 4 note); detail facts→info-card.
2. **shipments** — list `order_id` (F3), `vendor_id` → `row.vendor?.name` (F1, payload embed already loaded); detail already good.
3. **settlements/payouts** — **delete the stale HTML cell templates** in settlement-list:65 / payout-list:115 that shadow working VendorLookup TS cells; payout `settlement_id` → `settlement_number` (F3); **refactor both dialogs to real templates** composing entity-card/info-card/entity-label/status-chip (user-approved).
4. **returns/refunds** — return-list `order_id` + tenant/vendor (F3 eager loads); return-detail: facts→info-card (×40 blocks), hand-rolled `badge text-bg-light` → `status-chip`, hand-rolled shipment cards → entity-card/data-table, bespoke count pills → detail-tabs count slot; `order_item_id` stays as muted meta (name already shown); payment/refund ids stay (F4 canonical). refund-detail `order_item_id` stays as meta (F4); facts→info-card.
5. **price-lists** — items `variant_id` → variant label (F3); user-group anchor → entity-link (F5 #8); facts→info-card; keep related-ids-table.
6. **webhooks/loyalty** — delivery list/detail `webhook_id` → webhook_url primary + muted id (F3); loyalty reconciliation `tenant_name` (F3), risk-alerts `order_id`→order_number, `refund_id` stays F4.
7. **users/tenant-admins** — user-detail: drop id-only tenant row / show name+id (F1 payload); createdBy/updatedBy → actor-reference (F3 eager loads + F5 #6); tenant-admin-detail actor blocks → actor-reference.
8. **shipping-providers** — tenants-summary `binding.tenant.name` (F1), labels/quotes `order_number` (F3); vendor-roles `vendor_id` via VendorLookup (F2).
9. **rest found in audit** — vendors vendor-tenants-summary tenant name (F1) + tenant-binding consolidation (F5 #9); coupons: promote redemption user name to primary (F1), dedupe 4× restriction chip blocks + names (F3); products variant `#id` → sku/name (F1); reviews product/user names (F3) + image gallery polish; invoice/payment detail line-item vendor_id via VendorLookup (F2); payment-list currency via CurrencyLookup (F2); dashboard raw routerLink anchors → entity-link (keeps existing permission guard semantics); wallet/gift-cards/tags `public_id`/`job_id`/tag-id stay F4.

## Detail-page unification (Phase D)

Reference skeleton = **info-card style** (user-detail / shipping-provider-detail as living references; admins/admin-detail cleanest):
- `app-detail-page` → `app-detail-header` (readable name title, `subtitleReference`, status chip slot, actions slot) → quiet meta row (created/updated + by whom via actor-reference) → `app-detail-tabs` (Overview first) → body = 2-column responsive arrangement (main `app-info-card`s + side summary card) → related tables via `app-data-table` with `reference`+`referenceName` columns; status history via `app-status-timeline` where data exists; every section gets `app-empty-state`.
- Convert the 21 fact-grid pages (return, refund, wallet-case, shipment, payment, coupon, commission, order, notification, webhook-delivery, invoice, support-ticket, audit-log, seo-redirect, price-list, banner, product, review, flash-sale, user-group + any stragglers) mechanically: `dl.entity-detail__fact` block → `app-info-card` rows / `[infoCardRow]` projected semantic rows. Extend `info-card` minimally if a case doesn't fit (e.g. optional row icon/meta slot) rather than forking.
- Per-page before/after noted in the final summary; every touched page checked in dark mode + RTL.

## Verification

- Frontend: `npm run lint`; `npm run format` then `npm run format:check`; `npm run build`; `npm run gen:types:check` (after user refreshes the in-repo backend checkout + `npm run gen:types`); Vitest for all touched components' specs (new specs for every created/extended shared component); `npx knip` for dead-code check in touched areas.
- Backend: `./vendor/bin/pint --test` on changed files; targeted `php artisan test --filter=<Module>` for the touched modules (user-approved); no N+1 — every new field backed by an explicit eager load listed in the table above.
- Manual: touched list + detail screens in dark mode and RTL; final grep audit (`#{{`, `_id }}` as link text) reported with zero unexplained raw-ID-only links remaining; F4 fallbacks documented.

## Open questions → record in `admin-dashboard-frontend-documentation/frontend-implementation-plan.md` §14.3

- Webhook identity is its URL (`TenantWebhook` has no name column) — confirm URL-as-label is acceptable long-term.
- Commission rule id (`commission_rule_id`) has no destination/lookup — stays F4 fallback.
- Loyalty risk alerts are raw model arrays today; enriched inline rather than introducing an `AdminLoyaltyRiskAlertResource` — flag for the module's future spec pass.
- Variants have no admin route/destination — variant labels render as text (name + sku), not links.

## Summary deliverable (per §8)

Screens fixed, shared components created vs extended, patterns standardized, backend fields/eager-loads table, final grep audit result, per-detail-page before/after — all reported at the end.