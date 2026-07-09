# Spec-Kit Rollout Backlog

Live tracker for the repo-wide spec-kit rollout (see `prompt.md` at repo root for
the full task definition). Every module in `Modules/` is run through
`/speckit.specify → /speckit.clarify → /speckit.plan → /speckit.tasks → /speckit.taskstoissues`.
**`/speckit.implement` and `/speckit.converge` are never run as part of this
backlog** — a human runs them manually, per module, after reviewing the issued
tasks.

Re-read this file first in every session before resuming work, and update the
`Status` column as each pipeline stage completes:
`pending → specified → clarified → planned → tasked → issued`.

Numbering continues sequentially from the highest existing spec (`021-shipping`);
next is `022`. All numbers below are reserved for the whole backlog up front —
do not renumber later. `create-new-feature.sh` is only actually run for one
module at a time, immediately before specifying it.

Work proceeds **one dependency tier per session**, checkpointing with the user
at each tier boundary (not after every module).

## Corrections vs. the assumed buckets/tiers in `prompt.md`

- **Module count**: `prompt.md` says "49 modules"; the actual count of folders
  under `Modules/` is **53**. All 53 are listed below.
- **Currency is missing from every processing tier** in `prompt.md` despite
  being listed in the assumed AUDIT bucket. Verified via lightweight scan:
  `Currency` has real Services + populated routes (admin/tenant/user/vendor,
  22–29 lines each) — genuinely AUDIT. Placed in **Tier 8 (Finance)** next to
  `Tax`, since it's the closest thematic fit and `documentation/dependency-map.md`
  doesn't contradict this (Currency isn't mentioned there either).
- **Bucket verification (lightweight scan, this session)**: every other
  AUDIT/IMPLEMENT assumption in `prompt.md` was confirmed correct against real
  code (Controllers/Services/routes populated vs. empty-or-`.gitkeep`-only).
  No further corrections.
- **Address**: `Modules/Address` does not exist. Address logic already lives in
  `Modules/User` (`UserAddress` model, `UserAddressType` enum per the roadmap's
  `user_addresses` table). No standalone Address spec is needed — see the note
  row at the bottom of the table instead of a numbered entry.

## Backlog

| Module | Bucket | Tier | Spec slug | Status | Notes |
|---|---|---|---|---|---|
| Core | AUDIT | 1 — Infra | 022-core-audit | issued | Issues #1–#27 (27 tasks, 6 requirement groups). Branch `022-core-audit`. |
| Area | AUDIT | 1 — Infra | 023-area-audit | issued | Issues #28–#43 (16 tasks). Confirmed real bugs: Cities migration `down()` targets wrong table; missing `tenant_acl.php`/`vendor_acl.php`; unregistered `countries.export` permission. Branch `023-area-audit`. |
| Notification | AUDIT | 1 — Infra | 024-notification-audit | issued | Issues #44–#55 (12 tasks). Most mature module in the tier. One confirmed NON-NEGOTIABLE Principle II violation: `NotificationRepository` has no `extends` clause at all. Branch `024-notification-audit`. |
| Admin | AUDIT | 2 — Foundation | 025-admin-audit | issued | Issues #56–#74 (19 tasks, 5 requirement groups). Confirmed sound layering already; gaps: 401/403 envelope mismatch, missing `imports` queue name, zero test coverage, hardcoded import fallback password, 2 minor consistency fixes. Branch `025-admin-audit`. |
| Auth | AUDIT | 2 — Foundation | 026-auth-audit | issued | Issues #75–#102 (28 tasks, 6 requirement groups). Highest-severity findings in the rollout so far: account enumeration across 3 guards' login + forgot-password, User guard had zero brute-force lockout, zero route-level rate limiting anywhere in module. Branch `026-auth-audit`. |
| Tenant | AUDIT | 2 — Foundation | 027-tenant-audit | issued | Issues #103–#126 (24 tasks, 8 requirement groups). Docs describe an undeployed `stancl/tenancy` design (real mechanism is guard-based `ResolvesTenantContext`); 2 dead-end routes (500); public branch endpoint leaked all tenants' data unscoped; broken FormRequest (`request('id')` vs `route('id')`) crashed every branch update. Branch `027-tenant-audit`. |
| TenantAdmin | AUDIT | 2 — Foundation | 028-tenant-admin-audit | issued | Issues #127–#156 (30 tasks, 7 requirement groups). **Most severe tenant-isolation findings in the rollout**: `tenant_roles` has no `tenant_id` column at all (global role catalog) — cascades into a read leak, foreign-tenant role assignment, a SQL-error-throwing broken validation attempt, and a bulk-import path that can mutate another tenant's admin record. Branch `028-tenant-admin-audit`. |
| User | AUDIT | 2 — Foundation | 029-user-audit | issued | Issues #157–#175 (19 tasks, 4 requirement groups). Best tenant-isolation implementation in the tier (no gaps). Real findings are functional: `UserAddress` fully modeled (migration/model/enum) but zero API surface — customers can't manage addresses at all; `setFcmToken()` unroutable dead code. Branch `029-user-audit`. |
| Vendor | AUDIT | 2 — Foundation | 030-vendor-audit | issued | Issues #176–#198 (23 tasks, 4 requirement groups). **Second Critical dual-scoping gap in the rollout**: vendor-portal endpoints never validate `X-Tenant-ID` or `tenant_vendors.status=approved` — NON-NEGOTIABLE Principle IV, candidly documented by the module itself as unimplemented. Also missing `tenant_acl.php`/`vendor_acl.php`. Branch `030-vendor-audit`. |
| VendorAdmin | AUDIT | 2 — Foundation | 031-vendor-admin-audit | issued | Issues #199–#218 (20 tasks, 5 requirement groups). Repeats both Critical patterns from this tier: vendor-api dual-scoping unenforced (mirrors 030), `vendor_roles` has no `vendor_id` column (mirrors 028) — fixes reuse both sibling specs' precedent directly. Also hard-delete/soft-restore inconsistency. Branch `031-vendor-admin-audit`. |
| Settings | IMPLEMENT | 2 — Foundation | 032-settings | issued | Issues #219–#252 (34 tasks, 6 requirement groups + foundational phase). Module was 100% scaffold boilerplate. Spec written from `documentation/modules/settings.md`'s business brief; resolved all 3 documented "Open decisions" (no core_configs migration, Laravel `encrypted` cast not secrets manager, boolean-only flags). Patterns: Core's `CoreConfig` (typed registry), Vendor's dual-scope middleware (vendor-tenant reads). Branch `032-settings`. |
| Category | AUDIT | 3 — Catalog | 033-category-audit | issued | Issues #253–#280 (28 tasks, 6 requirement groups). No Critical/NON-NEGOTIABLE findings — most compliant module audited so far. Fixes: centralize tenant scoping into Repository, cross-tenant `parent_id` validation gap, unenforced 5-level nesting rule, `BaseCategoryResource` consolidation, dead `listForDropdown()`. Branch `033-category-audit`. |
| Brand | AUDIT | 3 — Catalog | 034-brand-audit | issued | Issues #281–#301 (21 tasks, 5 requirement groups). Critical: Vendor surface resolves tenant via nonexistent `VendorAdmin.tenant_id` — endpoint is non-functional (empty list/always-404), same root cause as `030-vendor-audit`'s finding and a bug in shared `app/Traits/ResolvesTenantContext.php` (flagged separately). Also missing per-tenant slug uniqueness. Branch `034-brand-audit`. |
| Product | AUDIT | 3 — Catalog | 035-product-audit | issued | Issues #302–#324 (23 tasks, 7 requirement groups). Two Critical/NON-NEGOTIABLE findings: third occurrence of the `VendorAdmin.tenant_id` bug (mirrors 030/034), and a genuine cross-tenant IDOR — variant/image update+delete verify parent product ownership but never check the child record actually belongs to that parent. Also: storefront wrongly requires auth (blocks guest browsing, contradicts docs). Branch `035-product-audit`. |
| Pricing | AUDIT | 3 — Catalog | 036-pricing-audit | issued | Issues #325–#348 (24 tasks, 6 requirement groups). Two Critical/NON-NEGOTIABLE findings: fourth occurrence in this tier of the `VendorAdmin.tenant_id` bug (via shared `ResolvesTenantContext` trait), and Stages import Coupon/Promotion/PriceList Eloquent models directly instead of contracts (Principle II violation, `FlashSaleStage` already does this correctly). Also: silent `active` filter no-op, stale dependency-map docs. Branch `036-pricing-audit`. |
| Search | IMPLEMENT | 3 — Catalog | 037-search | issued | Issues #349–#374 (26 tasks, 4 requirement groups + foundational phase). Module was 100% scaffold boilerplate, zero search-engine package installed. Spec scopes a DB-level MVP reusing `Product`'s existing `ProductFilter::search()` via a DI-bound contract (not a direct model import — applies the layering lesson from 036-pricing-audit), deferring Scout/Meilisearch to a future data-driven decision. Branch `037-search`. |
| Banner | AUDIT | 4 — Promotions & Content | 038-banner-audit | issued | Issues #375–392 (18 tasks, 5 requirement groups). Confirmed instance of the rollout's recurring `VendorAdmin.tenant_id` bug (latent — dead vendor route, non-exploitable today); undocumented Admin body-sourced `tenant_id` exception; doc claimed "scaffolded," module fully implemented. Branch `038-banner-audit`. |
| FlashSale | AUDIT | 4 — Promotions & Content | 040-flash-sale-audit | issued | Issues #393–413 (21 tasks, 7 requirement groups). Numbered `040` not `039` — a script race during creation skipped a number (see note below). Cleanest cross-module contract in the rollout (`FlashSalePriceResolverInterface`, correctly owned by FlashSale). Real gaps: `sold_count` never incremented anywhere (stock caps unenforceable), no checkout-time re-verification, status transitions race-prone (no transaction/lock). Branch `040-flash-sale-audit`. |
| Faqs | AUDIT | 4 — Promotions & Content | 039-faqs-audit | issued | Issues #414–432 (19 tasks, 5 requirement groups). Numbered `039` not `040` (see note below). Layering "mirror" reputation (cited by Category's docs) confirmed fair, but found a Critical cross-tenant category-linkage bug (same class as Category's own fix this rollout), a schema-drift crash risk (`updated_by` columns don't exist), and a Vendor surface with a guard but no real permission-key enforcement. Branch `039-faqs-audit`. |
| ContactMessage | AUDIT | 4 — Promotions & Content | 041-contact-message-audit | issued | Issues #433–451 (19 tasks, 7 requirement groups). Two Critical correctness bugs: Admin reports controller calls a nonexistent method (fatal crash on any exception), and `updated_by`'s FK constraint breaks every Tenant Admin status update. Zero rate limiting, repeating Auth's (026) already-flagged gap. Branch `041-contact-message-audit`. |
| Coupon | IMPLEMENT | 4 — Promotions & Content | 042-coupon | issued | Issues #452–496 (45 tasks, 8 requirement groups). Corrected a factually-wrong precedent claim in Pricing's own spec (036) — `CouponPriceResolverInterface` is owned by Coupon (mirroring FlashSale's real pattern), not Pricing. Also fixes a live cross-module schema-drift bug (`is_stackable` read by Pricing but never migrated in Coupon). Branch `042-coupon`. |
| Cms | IMPLEMENT | 4 — Promotions & Content | 043-cms | issued | Issues #497–533 (37 tasks, 7 requirement groups). Resolved all of `documentation/modules/cms.md`'s open decisions toward smallest-MVP (no revision history, no block editor, no platform-template inheritance). Corrected the public-read surface's wrong `auth:user-api` guard to guest-accessible, tenant-resolved-by-domain, mirroring Product's precedent. Flagged `documentation/planning/17-seo-storefront-cms.md` as describing a mismatched `Storefront` design, not this module. Branch `043-cms`. |
| Wishlist | AUDIT | 5 — Shopping | 044-wishlist-audit | pending | |
| Cart | AUDIT | 5 — Shopping | 045-cart-audit | pending | |
| Promotion | IMPLEMENT | 5 — Shopping | 046-promotion | pending | Depends on Coupon (042) + Pricing (036-audit). |
| Shipping | AUDIT | 6 — Fulfillment core | 047-shipping-audit | pending | |
| ShippingProvider | AUDIT | 6 — Fulfillment core | 048-shipping-provider-audit | pending | |
| Inventory | AUDIT | 6 — Fulfillment core | 049-inventory-audit | pending | |
| Order | IMPLEMENT | 7 — Orders & Payments | 050-order | pending | Must precede Payment/Refund/OrderReturn. |
| Payment | IMPLEMENT | 7 — Orders & Payments | 051-payment | pending | Depends on Order (050). |
| Refund | IMPLEMENT | 7 — Orders & Payments | 052-refund | pending | Depends on Payment (051). |
| OrderReturn | IMPLEMENT | 7 — Orders & Payments | 053-order-return | pending | Depends on Refund (052). |
| Tax | AUDIT | 8 — Finance | 054-tax-audit | pending | |
| BaseModule | AUDIT | 8 — Finance | 055-base-module-audit | pending | Confirmed real (framework/shared utility module) via scan. |
| Currency | AUDIT | 8 — Finance | 056-currency-audit | pending | Correction: absent from prompt.md's tier list; added here — see "Corrections" above. |
| Commission | IMPLEMENT | 8 — Finance | 057-commission | pending | |
| SettlementPayout | IMPLEMENT | 8 — Finance | 058-settlement-payout | pending | |
| Wallet | IMPLEMENT | 8 — Finance | 059-wallet | pending | Depends on GiftCard (060) + Loyalty (061) per prompt.md ordering. |
| GiftCard | IMPLEMENT | 8 — Finance | 060-gift-card | pending | Sequenced before Wallet per prompt.md, though numbered after — Wallet's spec should reference this one. |
| Loyalty | IMPLEMENT | 8 — Finance | 061-loyalty | pending | Sequenced before Wallet per prompt.md, though numbered after — Wallet's spec should reference this one. |
| SupportTicket | AUDIT | 9 — Operations & platform | 062-support-ticket-audit | pending | |
| Dashboard | IMPLEMENT | 9 — Operations & platform | 063-dashboard | pending | |
| Reports | IMPLEMENT | 9 — Operations & platform | 064-reports | pending | |
| AuditLog | IMPLEMENT | 9 — Operations & platform | 065-audit-log | pending | |
| MediaUpload | IMPLEMENT | 9 — Operations & platform | 066-media-upload | pending | |
| ImportExport | IMPLEMENT | 9 — Operations & platform | 067-import-export | pending | |
| MarketplaceOperations | IMPLEMENT | 9 — Operations & platform | 068-marketplace-operations | pending | |
| Webhook | IMPLEMENT | 9 — Operations & platform | 069-webhook | pending | |
| RecommendationEngine | IMPLEMENT | 10 — Discovery, growth, storefront | 070-recommendation-engine | pending | Lowest priority, P2/P3. |
| Review | IMPLEMENT | 10 — Discovery, growth, storefront | 071-review | pending | Lowest priority, P2/P3. |
| Seo | IMPLEMENT | 10 — Discovery, growth, storefront | 072-seo | pending | Lowest priority, P2/P3. |
| Storefront | IMPLEMENT | 10 — Discovery, growth, storefront | 073-storefront | pending | Lowest priority, P2/P3. |
| PriceList | IMPLEMENT | 10 — Discovery, growth, storefront | 074-price-list | pending | Lowest priority, P2/P3. |

**Address** — no `Modules/Address` folder exists; no spec needed. Address logic
lives inside `Modules/User` (see the `029-user-audit` row).

## Tier checkpoint log

- **Tier 1 (Infra: Core, Area, Notification) — completed 2026-07-07.** 3 specs issued (`022-core-audit`, `023-area-audit`, `024-notification-audit`), 55 GitHub issues created (#1–#55) across 3 branches. Zero application code touched. Tier 2 (Foundation: Admin, Auth, Tenant, TenantAdmin, User, Vendor, VendorAdmin, Settings) is next, pending user go-ahead.
- **Tier 2 (Foundation: Admin, Auth, Tenant, TenantAdmin, User, Vendor, VendorAdmin, Settings) — completed 2026-07-07/08.** 8 specs issued (`025`–`032`), 197 GitHub issues created (#56–#252) across 8 branches. Two Critical/NON-NEGOTIABLE dual-scoping gaps found (Vendor 030, VendorAdmin 031) plus a global-role-catalog tenant-isolation break (TenantAdmin 028) and Auth's zero-brute-force-lockout/no-rate-limiting findings (026). Zero application code touched. Tier 3 (Catalog) is next, pending user go-ahead.
- **Tier 3 (Catalog: Category, Brand, Product, Pricing, Search) — completed 2026-07-08.** 5 specs issued (`033`–`037`), 122 GitHub issues created (#253–#374) across 5 branches. Discovered a systemic bug — `app/Traits/ResolvesTenantContext.php::resolvedTenantId()` reads a `VendorAdmin.tenant_id` attribute that doesn't exist — recurring as the tier's Critical finding in Brand (034), Product (035), and Pricing (036), on top of Vendor's (030) own already-issued fix; flagged separately as a cross-cutting task outside the spec-kit rollout (not tracked as a numbered spec). Product (035) additionally had a confirmed cross-tenant IDOR on variant/image mutation and a storefront wrongly requiring auth. Pricing (036) had a Module-First Architecture violation (Stages importing sibling Eloquent models directly). Category (033) was the cleanest audit in the rollout so far — no Critical findings. Search (037) was pure scaffold; spec scopes a DB-level MVP, deferring Scout/Meilisearch. Zero application code touched. Tier 4 (Promotions & Content: Banner, FlashSale, Faqs, ContactMessage, Coupon, Cms) is next, pending user go-ahead.
- **Tier 4 (Promotions & Content: Banner, FlashSale, Faqs, ContactMessage, Coupon, Cms) — completed 2026-07-09.** 6 specs issued (`038`–`043`), 159 GitHub issues created (#375–#533) across 6 branches. **Numbering note**: a script race during branch creation caused FlashSale and Faqs to swap their expected numbers — FlashSale is `040-flash-sale-audit` and Faqs is `039-faqs-audit` (opposite of the originally reserved order); all six modules and all 159 issues were still created correctly, only the slug/number pairing shifted. No Critical/NON-NEGOTIABLE tenant-isolation breaks this tier (a step down in severity from Tiers 2–3), but two Critical *correctness* bugs in ContactMessage (fatal crash in the reports controller; an FK mismatch that breaks every Tenant Admin status update) and a Critical *class* of gap in Faqs (cross-tenant category linkage, mirroring Category's own fix from Tier 3) and FlashSale (unenforceable stock caps — `sold_count` never incremented anywhere). Banner carried a latent, non-exploitable instance of the rollout's recurring `VendorAdmin.tenant_id` bug. Coupon's IMPLEMENT spec corrected a factually-wrong cross-module precedent claim in Pricing's own audit (036) — `CouponPriceResolverInterface` belongs to Coupon, not Pricing, per FlashSale's real (not claimed) pattern — and fixed a live schema-drift bug (`is_stackable` read by Pricing but never migrated). Cms's IMPLEMENT spec resolved all of its own documented open decisions toward the smallest MVP and corrected a wrong-guard bug on its public read surface. `updated_by`/`created_by` polymorphic-morph-column gaps are now a confirmed 3-module recurring pattern (Faqs, ContactMessage, plus earlier precedent) — future audits should check for it by default. Zero application code touched. Tier 5 (Shopping: Wishlist, Cart, Promotion) is next, pending user go-ahead.
