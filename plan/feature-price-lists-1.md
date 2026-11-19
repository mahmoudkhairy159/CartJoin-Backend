---
goal: 'Make CartJoin price lists safe for segmented pricing and extend them for wholesale'
version: '1.0'
date_created: '2026-11-19'
last_updated: '2026-11-19'
owner: 'CartJoin engineering'
status: 'In progress'
tags: ['feature', 'pricing', 'marketplace', 'migration', 'b2b']
---

# Introduction

![Status In progress](https://img.shields.io/badge/status-In%20progress-yellow)

Deliver this work in four releases. The first protects private prices and fixes list selection and editing. The second aligns the storefront, cart, and checkout. The third adds the tools merchants need to operate wholesale pricing. The fourth adds contracted catalogs and vendor participation. Each release has its own acceptance and rollout gates.

Paths are relative to `CartJoin-Backend` unless they start with the name of a sibling CartJoin repository. Dependencies are listed in each task. Tasks in the same phase can run in parallel once their dependencies are satisfied.

## 1. Requirements & Constraints

- **SEC-001** Resolve tenant and buyer from server context. Tenant-owned reads and writes retain Eloquent tenant scope and explicit repository predicates. Wrong-tenant resources return `404`. Vendor work requires the authenticated vendor, active tenant workspace, and approved tenant–vendor link. Guests qualify only for explicitly public lists.
- **SEC-002** Going forward, `audience_type` is an explicit integer-backed enum with `1 = tenant_wide` and `2 = customer_group`. A missing audience on a legacy row means `review_required` and is ineligible. Group membership is explicit. Retire the automatic enrollment promise and keep the legacy `is_default` field readable for compatibility.
- **REQ-001** Filter by sellable SKU, tenant, payable currency, active state, tenant-local date, audience, and eligible quantity before choosing the winner. Use group-specific over tenant-wide, then higher merchant priority, then higher list ID for a stable legacy tie-break. Within the winning list choose the highest threshold at or below the requested quantity. The existing regular-tier and variant-price fallbacks still follow list resolution. A lower eligible flash price can replace the winning base price.
- **REQ-002** Treat `valid_from` and `valid_to` as inclusive calendar dates in the tenant timezone, with UTC as the fallback. Validate partial edits against the merged stored window. Derive `review_required`, `disabled`, `scheduled`, `live`, and `expired` from the same policy used by the resolver. Add `draft` when versioned publishing ships.
- **REQ-003** Use the stored cart currency for a buyer with an active cart and the configured default cart currency otherwise. Resolve list eligibility in that payable currency. Convert the resolved unit amount once for display and mark it as an estimate when currencies differ. A currency selector continues to choose display currency. Preserve existing foreign-currency carts. Native fixed-price checkout in additional currencies requires a separate payments, refunds, and settlement release.
- **REQ-004** Preserve the existing item POST as an upsert. Manage deletion explicitly. Require optimistic revisions for the new dashboard mutations, validate complete input before writing, and make currency immutable on populated lists. Use a separate tier-aware write contract when multi-tier data ships.
- **SEC-003** Buyer payloads, public caches, SEO, and search indexes contain no private pricing context such as group IDs, list IDs, internal policy, or vendor funding. Return buyer-specific quotes privately. Finance and authorized staff can read the internal order decision through existing scoped services.
- **CON-001** Follow module layers, the response envelope, enum and Boolean conventions, custom guard ACLs, and `DECIMAL(10,2)` with bcmath. Keep price-list data in PriceList and expose it across modules through contracts. Use additive forward migrations and queued jobs for large imports and exports.
- **CON-002** Use checkout’s existing revision and `422` re-quote flow. Enforce a supplied revision immediately. Require revisions from compatible clients after the storefront rollout and monitor older integrations before enforcement. Preserve placed-order totals and historical checkout snapshots.

## 2. Implementation Steps

### Implementation Phase 1

- GOAL-001 — Protect private prices, correct list selection and dates, and ship safe management.

| Task | Description | Completed | Date |
|---|---|---|---|
| TASK-001 | In `Modules/PriceList/App/Services/UserGroupService.php` and the tenant `UserGroupController::destroy`, block deletion of a referenced group with `409`. Serialize deletion with list create, audience changes, and publication using the same group-row lock. Replace the list-to-group `SET NULL` foreign key with a restrictive relationship after testing full tenant teardown. Review the existing whole-tenant deletion path and order dependent deletion there if required. | | |
| TASK-002 | Add forward migrations in `Modules/PriceList/Database/migrations/` to repair a missing `min_quantity`, normalize legacy null thresholds to `1`, and add nullable `audience_type`, integer `priority` defaulting to `0`, and `revision` defaulting to `1`. Record migration ownership of the repaired column so rollback preserves a pre-existing column. Add an idempotent tenant-scoped reconciliation command that inventories legacy audiences, sets explicit group audiences for valid same-tenant links, and can mark legacy nulls as public only from a reviewed manifest. Keep unresolved and orphaned rows in review with their original values available for audit. Deploy the group-deletion guard before reconciliation. Depends on TASK-001. | | |
| TASK-003 | Refactor `PriceListResolver::resolve` to select eligible entries through their parent lists in one scoped query using REQ-001. Share tenant-local calendar evaluation with resource status and request validation. In `PriceListService::createOne` and `updateOne`, require explicit public intent, preserve audience on an omitted update field, and validate merged dates. During client coexistence accept a valid explicit group from legacy writers. Require the new audience field for new public lists or audience changes that would widen access. Preserve outcome samples from the audience-safe previous selection policy for comparison. Depends on TASK-002. | | |
| TASK-004 | Update `PriceListService::syncItems`, `getItems`, `deleteItem`, `SyncItemsRequest`, `UpdatePriceListRequest`, and tenant resources. Validate unique IDs, same-tenant variants and supported ownership, amounts from `0.00` through `99999999.99` with at most two decimals, and thresholds of at least `1`. Cap a bulk request at 200 rows and page size at 100. Reject the entire batch on an invalid row with indexed `422` errors. Preserve the threshold when updating an existing row with an omitted threshold. Use one scoped bulk upsert and lock the list during mutations. Return `404` for an absent item under the selected list. Expose `revision`, accept `expected_revision`, and return `409` with the current revision on conflict. During coexistence increment revision for legacy calls too, then require it for supported dashboard writes after rollout. Block currency changes while the list has items. Depends on TASK-002. | | |
| TASK-005 | Update the Tenant Dashboard price-list form, detail, and API client. Add explicit audience, priority, effective state, and server pagination. Submit changed rows only, delete persisted rows through the explicit endpoint, and preserve unsaved work on conflict. Treat a saved SKU as immutable and require an explicit remove/add to change it. Correct the bilingual replacement warning. Remove the default group toggle and automatic-assignment wording from the group form. Depends on TASK-003 and TASK-004. | | |
| TASK-006 | Add `GET /api/admin/v1/price-lists/{id}/items` under `price_lists.show` with stable pagination. Add readable tenant and group labels, effective state, and `items_count` to admin detail. Keep existing embedded detail items during coexistence and add `include_items=0` for the updated Admin Dashboard. Load the Items tab lazily in the admin price-list detail. Depends on TASK-003 and TASK-004. | | |
| TASK-007 | Update backend module docs, API reference, Postman collections, and dashboard guides for explicit audience, upsert/delete, effective dates and states, and default-group behavior. Reconcile a pilot tenant, compare changed prices before enablement, and enable per tenant only after reviewing list shadowing and legitimate public lists. Depends on TASK-005 and TASK-006. | | |

**Release gate** Group deletion leaves prices private. Unclassified rows are excluded and visible to staff for review. Tenant and admin can reach an item beyond the first 200. Bad batches commit zero changes. Test a fresh schema, an original schema without the column, and a schema where the original add migration ran. Roll back selection or UI changes to the last audience-safe build and retain the additive schema and delete protection.

### Implementation Phase 2

- GOAL-002 — Use one pricing context across buyer surfaces and keep checkout decisions auditable.

| Task | Description | Completed | Date |
|---|---|---|---|
| TASK-008 | In `Modules/Pricing`, add a shared context builder and `BuyerPayableCurrencyInterface`. Bind a read-only adapter in Cart that uses `CartRepository::findActiveForBuyer` without calling Cart pricing, creating a cart, or repricing it. Use the application default for guests or buyers without an active cart. Reject a claimed buyer or audience in the request. Add `mode=display` to `PriceQuoteController::show` and `POST /api/user/v1/price-quotes/display` for up to 50 sellable variants. Reuse `PriceResolver::forDisplay` and load group membership once per batch. Keep the current single-variant default mode for legacy consumers. Return payable and display unit amounts and currency codes. Extend the Currency conversion service to convert from the actual payable currency. When a display rate is unavailable, return payable currency and suppress the estimate. Depends on TASK-007. | | |
| TASK-009 | Sanitize the buyer-facing `PriceQuoteResource` with an allowlist before recording internal provenance. Keep shared `StorefrontCompositionService` payloads free of buyer prices and return the display quote and batch overlay with `Cache-Control: private, no-store`. Keep the public catalog and SEO amounts scoped to public catalog pricing. Reuse the publish/variant visibility validation for single and batch queries, then verify auth and tenant isolation across sequential requests. Depends on TASK-008. | | |
| TASK-010 | In the Storefront, wire `catalog.api.ts`, `product.component.ts`, and its template to refresh the display quote on sign-in, sign-out, variant, quantity, and display-currency changes. Cancel superseded requests and clear the prior personalized price on identity or SKU change. Use the batch route for visible listing cards at quantity `1`, with a public starting price label while loading or after an error. Label filters and sorting as catalog-price based until a priced search implementation can sort and filter the complete result set. Keep structured data scoped to the public catalog. Depends on TASK-009. | | |
| TASK-011 | Carry the winning list ID, entry ID, and selection rule in private pricing state from `BasePriceStage` through `CartQuoteService` to `CheckoutService`. Add a nullable internal `price_list_snapshot` JSON column on order items with source references, list revision, unit amount, payable currency, and calculation time. Use scalar identifiers so historical orders survive list removal. Use the same resolved line decision for totals and persistence in the checkout transaction. Exclude provenance from the public revision hash and keep buyer-confirmable amounts, shipping, and terms in it. Exercise the current Storefront `checkout.store.ts` re-quote flow, add missing-revision telemetry, and enforce revisions after supported clients send them. Keep historical records with unknown provenance readable. Depends on TASK-009. | | |
| TASK-012 | Fix vendor Product Price tier selection separately from price-list precedence. In `CartQuoteService::priceLines` and the display context, use the vendor associated with the sale-eligible variant in the active tenant. In `BasePriceStage::resolveUnit`, resolve an eligible vendor-owned regular tier first, then an eligible tenant regular tier, then the regular variant price when no list applies. Test the actual vendor API and buyer cart together before enabling this price change. Document the behavior in the Vendor Dashboard guide and update its pricing copy when released. Depends on TASK-008. | | |
| TASK-013 | Update bilingual Client Docs to describe group assignment, tenant-wide pricing, display versus payable currencies, and tenant editing versus admin oversight. Update the Platform Frontend guides, captions, and demo fixtures to match the released contracts. Depends on TASK-010 and TASK-011. | | |

**Release gate** A guest and member browsing the same SKU receive their own eligible price at the same quantity and time. The payable display-unit amount matches the cart merchandise basis before cart-only discounts and tax. A stale revision returns the existing checkout error before payment. Shared cache and SEO carry no private pricing data. Compare old and new server quotes on pilot traffic and inspect error rates, fallback rates, and request cost. Roll back the display overlay independently while retaining server-authoritative checkout and audience protection.

### Implementation Phase 3

- GOAL-003 — Deliver publishable wholesale lists, staff preview, bulk operations, and quantity tiers.

| Task | Description | Completed | Date |
|---|---|---|---|
| TASK-014 | Add `price_list_versions` and `price_list_version_items` under the PriceList module. Keep the list ID stable. Store audience, priority, currency, window, effective publication time and rule settings in each published version. Backfill one version and one threshold per legacy item. Resolve the latest published version whose activation time has arrived, then evaluate its window. An expired replacement drops the list out of eligibility and does not revive an earlier version. Keep draft edits mutable under revision and freeze published revisions. Add publish and rollback-to-version actions with explicit ACLs. Audit actor, time, and diff through `AuditLogServiceInterface`. Rollback publishes a copy of a prior vetted version with a new revision. Depends on Phase 2 release gate. | | |
| TASK-015 | Add a tenant staff preview for draft and live lists, with an actual tenant customer, SKU, quantity, payable currency, and evaluation date. Return eligibility, fallback reason, applied tier and changed price with the existing staff permission scope. Add a tenant editor workflow to clone a draft, preview, publish now, or schedule publication. Reject stale revisions and conflicting publication times. Eligibility follows the effective time even when queue workers are delayed. Depends on TASK-014. | | |
| TASK-016 | Add multiple tiers keyed by `(version_id, variant_id, min_quantity)` and calculate the highest eligible threshold within the winning list. Add an optional percentage adjustment over the eligible regular unit price for included tenant-owned SKUs. An eligible fixed SKU tier overrides the adjustment within the winning list. Round once to two decimals after the adjustment and before multiplying by quantity. Surface which tier takes effect in staff preview and show permitted next price breaks on the storefront. Keep pack increments and minimum order quantity separate from price thresholds and enforce them on both cart mutation and checkout when offered. Retire legacy writers before allowing multi-tier publication and reject legacy item writes on versioned lists. Depends on TASK-014 and TASK-015. | | |
| TASK-017 | Add queued CSV import and export under the existing `imports` and `exports` queues. Reuse the Product import job pattern. Use a tenant-scoped SKU lookup, decimal-string amounts, version and revision checks, duplicate detection, and a dry-run report with row errors. Apply a validated file once to a draft under lock using a persisted import ID and expected revision. Publish through the same staff action as manual edits. Export through authorized private downloads. Depends on TASK-014 and TASK-016. | | |

**Release gate** A draft has zero buyer effect until publication, activation occurs at the declared time, a higher tier wins only at its threshold, and a failed or repeated import cannot partially update a draft. Existing single-tier prices compare equal after backfill. Downgrade by disabling new publishing and reactivating a vetted legacy-compatible version. Keep immutable history and a version-aware reader while any multi-tier version remains active.

### Implementation Phase 4

- GOAL-004 — Add contracted catalogs and vendor participation after wholesale operation is stable.

| Task | Description | Completed | Date |
|---|---|---|---|
| TASK-018 | Add tenant-scoped company and location assignments and storefront-channel assignments to published versions where merchants need contracted assortments. Keep assortment visibility separate from pricing fallback. Derive location membership and storefront channel on the server. Order eligible rows by company location, company, customer group, then tenant-wide. Within an audience rank prefer a matching channel assignment, then merchant priority and list ID. Add a buyer-context preview for those assignments and use the same context in product, cart and checkout. Depends on Phase 3 release gate. | | |
| TASK-019 | Reuse the vendor participation pattern in `Modules/FlashSale/App/Services/FlashSaleProductService.php` for vendor SKU proposals. Require a vendor-approved per-unit price floor, explicit promotion stacking, and a recorded funding owner before new marketplace list terms can be published. Default approved contracted prices to vendor-funded. For tenant-funded agreements, carry the approved funding as a separate order-line amount into commission and settlement and allocate it proportionally on partial refunds using the existing cent allocation patterns. Add the Vendor Dashboard proposal workflow under vendor and tenant scope. Phase rollout per tenant with verified agreement terms and reconciliation of paid, refunded, and settled orders. Depends on Phase 3 release gate. | | |

**Release gate** Company and channel restrictions are enforced in product visibility and checkout. Vendor contracts reproduce the published customer price, commission basis, and payout amounts through partial refund and settlement. Historical orders remain explainable after the underlying list is archived.

## 3. Alternatives

- **ALT-001** Selecting one list before looking at items has simpler queries. It also allows a list with a different SKU or threshold to suppress valid prices, so the plan selects eligible entries first.
- **ALT-002** Assigning the globally cheapest eligible price favors buyer savings but can bypass the most specific commercial agreement. The plan chooses by audience and merchant priority, with conflict preview.
- **ALT-003** Replacing all rows from the current editor would require a complete list payload and stronger concurrency controls. The plan uses paginated upserts and explicit deletion plus revision checks.
- **ALT-004** Treating the locale currency as payable would require an end-to-end migration across shipping, payment, refunds, wallet, commission, and settlement. The first buyer release preserves the existing payable currency and exposes display conversion separately.

## 4. Dependencies

- **DEP-001** Tenant context, tenant timezone settings, approved vendor relationships, and tenant customer membership already exist. These are the authoritative inputs for eligibility.
- **DEP-002** Deploy additive API fields and routes before their dashboard or storefront consumers. Enforce stricter write or checkout preconditions after supported clients have migrated. Maintain audience protection throughout deployment and rollback.
- **DEP-003** Use existing checkout revision handling, AuditLog, queue and private-file conventions, and Flash Sale vendor approvals. Phase 4 vendor funding also depends on Order, Commission, Refund, and SettlementPayout consumers.

## 5. Files

- **FILE-001** Backend PriceList `App/Services/{PriceListResolver,PriceListService,UserGroupService}.php`, management controllers and Form Requests, resources, route and ACL files, migrations, and `Tests/Feature/`.
- **FILE-002** Backend `Modules/Pricing/App/Http/Controllers/User/PriceQuoteController.php`, `Modules/Pricing/App/resources/User/PriceQuote/PriceQuoteResource.php`, `Modules/Pricing/App/Services/{PriceResolver,Stages/BasePriceStage}.php`, and `Modules/Currency/App/Support/CatalogCurrency.php`.
- **FILE-003** Backend `Modules/Storefront/App/Services/StorefrontCompositionService.php`, `Modules/Cart/App/Services/{CartService,CartQuoteService}.php`, `Modules/Invoice/App/Services/CheckoutService.php`, and `Modules/Order/App/Models/OrderItem.php` and its order-item migration directory.
- **FILE-004** `CartJoin-Tenant-Dashboard-Frontend/src/app/features/price-lists/`, `src/app/features/user-groups/pages/user-group-form/`, `src/app/domain/models/price-list.model.ts`, `public/i18n/{en,ar}.json`, and `tenant-dashboard-frontend-documentation/` in the same repository.
- **FILE-005** `CartJoin-Admin-Dashboard-Frontend/src/app/features/price-lists/` and `admin-dashboard-frontend-documentation/features/price-lists.md` in the same repository.
- **FILE-006** `CartJoin-Storefront-Frontend/src/app/core/api/catalog.api.ts`, `src/app/features/product/`, `src/app/shared/components/product-card/`, and `src/app/features/checkout/checkout.store.ts` in the same repository.
- **FILE-007** `CartJoin-Vendor-Dashboard-Frontend/src/app/features/products/services/product-prices-api.service.ts` is the current vendor pricing contract. Changes to the dashboard proposal workflow belong in Phase 4. Update vendor pricing guidance alongside TASK-012.
- **FILE-008** `CartJoin-Client-Docs/content/docs/{en,ar}/features/pricing.mdx` and `content/feature-library.json` in that repository. Update `CartJoin-Platform-Frontend/src/app/guides/tour-inventory.json`, the related captions, and `scripts/product-demo/guest-fixtures.cjs` in the Platform repository.
- **FILE-009** Backend `documentation/modules/{price-list,pricing}.md`, `documentation/api-reference.md`, and relevant collections and builder inputs in `documentation/postman/`.

## 6. Testing

Repo instructions require explicit confirmation before running tests. The following cases are release acceptance criteria.

- **TEST-001** PriceList HTTP tests cover guard and ACL checks, cross-tenant `404`, referenced group deletion, revoked membership, legacy null reconciliation, approved public lists, and whole-tenant teardown with the production database engine. Exercise all three migration baselines listed in Phase 1.
- **TEST-002** Resolver cases cover a newer list missing the SKU, a newer nonqualifying threshold, group versus public, two eligible groups, priority ties, disabled and future lists, the first and last moment of the tenant-local end date, and same-day validity. Test a partial edit that would invert the stored interval.
- **TEST-003** Admin and tenant API tests cover pagination past 200 rows, all-or-nothing validation, a saved-row SKU change, explicit delete, guarded ownership, currency immutability, and concurrent writes with the same revision. Frontend tests verify conflict recovery and that only changed rows are submitted.
- **TEST-004** Buyer tests compare guest and member product, cart and checkout at each threshold and currency. Cover default and existing foreign-currency carts, membership changes mid-session, flash and coupon interactions, private cache isolation, stale or omitted checkout revisions during rollout, and internal price provenance on new orders.
- **TEST-005** Publication tests cover cloning, preview, same-time publication rejection, future activation, expiry, rollback, and checkout during publication. Tier/import tests cover threshold boundaries, fixed versus percentage pricing, invalid and repeated imports, revision conflicts, and zero changes after failure.
- **TEST-006** Contracted catalog and vendor tests cover company/location and channel scope, approved vendors, stacking policy, floor enforcement, tenant-funded allocations, and commission/settlement totals before and after a partial refund.

## 7. Risks & Assumptions

- **RISK-001** Legacy nulls are ambiguous. Produce a tenant-level reconciliation report, review intentionally public lists and quarantine unresolved rows. Track the count of ineligible unclassified lists until it reaches zero or the tenant intentionally archives them.
- **RISK-002** Corrected precedence and vendor tier selection change the amount some buyers pay. Compare rule and monetary outcomes in a staff-only pilot, record aggregate change counts, and track unexpected quote mismatches. Preserve the audience-safe fallback in both paths.
- **RISK-003** Personalized cards can add query cost. Enforce the batch limit, load audience membership once, and check that query count and latency remain bounded as visible SKU count grows. Use a public catalog price during an overlay failure with a clear price label.
- **RISK-004** Older dashboards and integrations can send stale writes or omit checkout revisions. Stage consumer migrations before enforcing new preconditions. Retain a compatible reader or previously vetted version for rollback after tier rollout.
- **ASSUMPTION-001** Phase 1 keeps manual membership and fixes the default-group promise. Automatic enrollment would affect customer eligibility and deserves a separate tenant opt-in feature.
- **ASSUMPTION-002** Tenant/company/channel context and vendor-funded settlement are later releases. The implementation owner can ship the pricing correctness and buyer releases independently of merchant demand for full B2B.

## 8. Related Specifications / Further Reading

- [Current PriceList module](../documentation/modules/price-list.md) and [Feature 074](../specs/074-price-list/spec.md)
- [Pricing module](../documentation/modules/pricing.md) and [CartJoin constitution](../.specify/memory/constitution.md)
- [BigCommerce price-list assignments and fallback](https://docs.bigcommerce.com/developer/api-reference/rest/admin/management/price-lists)
- [Shopify B2B catalog configuration](https://help.shopify.com/en/manual/b2b/catalogs/creating-catalogs) and [quantity rules](https://help.shopify.com/en/manual/b2b/catalogs/quantity-pricing)
- [Adobe Commerce shared catalog pricing](https://experienceleague.adobe.com/en/docs/commerce-admin/b2b/shared-catalogs/define/catalog-shared-pricing-structure)
- [commercetools price selection](https://docs.commercetools.com/api/pricing-and-discounts-overview#price-selection)
