# Documentation Audit Report

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Date:** 2026-07-03
**Scope:** Full `documentation/` tree audited against the live codebase (`Modules/*`, `config/auth.php`, per-module `config/acl.php` / `tenant_acl.php` / `vendor_acl.php`, route files, migrations, `modules_statuses.json`, `documentation/postman/*`).
**Verified ground truth used throughout:**

- Guards (all JWT, `config/auth.php`): `admin-api` → `Admin`, `tenant-api` → `TenantAdmin`, `vendor-api` → `VendorAdmin`, `user-api` → `User`.
- Route prefixes: `api/{admin|tenant|vendor|user}` from each module `RouteServiceProvider` + `v1` inside route files → `/api/{surface}/v1/...`.
- 16 active modules + Notification (infra): Auth, Admin, User, Tenant, TenantAdmin, Vendor, VendorAdmin, Area, Currency, Tax, Core, Brand, Category, Faqs, ContactMessage, SupportTicket.
- 57 module folders exist under `Modules/` (incl. `BaseModule`); 55 docs exist under `documentation/modules/`.
- ACL is **per-module**: `Modules/<Name>/config/acl.php` (admin keys), `tenant_acl.php` (10 modules), `vendor_acl.php` (Brand, VendorAdmin). There is **no global `config/acl.php`**.

---

## A. Cross-Document Drift

| # | Severity | Location | Finding | Fix |
|---|---|---|---|---|
| A1 | High | `ai-context.md` "Active Modules" | Lists only 9 modules (Admin, Area, ContactMessage, Core, Currency, Notification, SupportTicket, Tenant, User). Missing: **Auth, Brand, Category, Faqs, Tax, Vendor, VendorAdmin, TenantAdmin** | Rewritten in Batch 1 — full 16 + Notification table, links to matrix |
| A2 | High | `ai-context.md` "Guards" | Guard names wrong: `admin`, `tenant-admin`, `vendor`, `api`. Actual: `admin-api`, `tenant-api`, `vendor-api`, `user-api` | Fixed in Batch 1 |
| A3 | Medium | `ai-context.md` "Route File Mapping" | Prefixes shown as `/api/admin/` etc. — missing `/v1` segment | Fixed in Batch 1 |
| A4 | High | `ai-context.md` phase list | Marks Vendor, VendorAdmin (Phase 2), Tax (Phase 5), Brand/Category (Phase 1) as "to build" — all are **implemented** | Fixed in Batch 1 |
| A5 | High | Phase numbering | Three schemes in use: `project-overview.md` uses **Phase 0–8**; `ecommerce-roadmap.md`, `planning/00-index.md`, `ai-context.md` use **Phase 0–14**. Phase 1/2 contents also differ between roadmap ("Promotions & Content") and planning index ("Vendor, VendorAdmin, Content & Promotions") | Canonical scheme = roadmap 0–14. `project-overview.md` needs a mapping note (Batch 4); README "8-phase" label fixed in Batch 1 |
| A6 | High | `README.md` Postman table | Filenames are wrong — links use `Admin-APIs.postman_collection.json` (hyphens); actual files use spaces: `Admin APIs.postman_collection.json`. **All four links broken.** Request counts stale: doc says 194/96/54/42; actual collections contain **235/130/65/53** requests | Fixed in Batch 1 |
| A7 | Medium | `api-reference.md` "API Surfaces" | Endpoint counts stale: said 217/99/267/40. Static analysis gives ≈258/133/73/62 implemented; the old `267` for user-api included ~180 stub `apiResource` routes that every scaffolded module registers in its `user-api.php` | **Fixed in Batch 2** — table updated with implemented counts + scaffold-stub caveat |
| A8 | Medium | `README.md` line "8-phase implementation roadmap" | Roadmap actually has 15 phases (0–14) | Fixed in Batch 1 |
| A9 | Medium | Module count reconciliation | 57 folders vs 55 docs vs 55 entries in `modules_statuses.json` (missing `Reports`, `StoreCreditWallet`). Originally: `address.md` had no folder; `CommerceReport`/`Wallet` folders had no docs; name mismatches `return.md` ↔ `Modules/OrderReturn`, `reports.md` ↔ two report folders. **Resolved 2026-07-03:** address.md folded into user.md; Reports/Wallet consolidated (see Resolutions); only `return.md` ↔ `OrderReturn` mapping note remains in the matrix | Matrix updated; resolutions recorded below |
| A10 | High | Duplicate scaffold folders | Was: `Modules/CommerceReport` vs `Modules/Reports`, and `Modules/Wallet` vs `Modules/StoreCreditWallet` | **Resolved 2026-07-03** — `Reports` and `Wallet` are canonical; duplicates removed (see Resolutions) |
| A11 | Medium | Sanctum references | Correctly clarified (historical notes only): `modules/auth.md`, `modules/vendor.md`. **Still stale:** `planning/04-auth-authorization.md`, `planning/09-api-code-structure.md`, `workflows/authentication.md`, `workflows/user-management.md` — vendor auth reality is JWT `vendor-api` | Batch 4 |
| A12 | High | `AGENTS.md` + `.specify/memory/constitution.md` (Principle IV) | Say "**Three** JWT guards" and "Vendor Admin guard (`vendor`) is planned but not yet implemented". Reality: `vendor-api` guard is live in `config/auth.php` with 60+ vendor routes | Constitution governance requires a versioned amendment — see Open Questions. Docs must not copy this stale claim |
| A13 | Medium | Status labels | README matrix labels all 39 non-active modules "Planned", but 38 have `Modules/<Name>/` folders (28 with real migrations/models) — they are **Scaffolded** per definitions. Only Address is genuinely Planned (no folder) | Fixed in Batch 1 — 4-status matrix |
| A14 | Low | `ai-context.md` "ACL config" row | Said `config/acl.php` ambiguously; actual pattern is per-module, three files (`acl.php`, `tenant_acl.php`, `vendor_acl.php`) | Fixed in Batch 1 |
| A15 | Low | Status banners | Only 8/55 module docs have a Status banner (auth, brand, category, currency, faqs, tax, vendor, vendor-admin). 5/8 workflows lack planned-status banners (authentication, customer-management, product-catalog, tenant-management, user-management) | Template mandates banner (Batch 1); apply in Batches 2–4 |
| A16 | Low | `ai-context.md` Phase 13 | References a `Subscription` module that has no folder, no doc, and no roadmap entry elsewhere | Removed in Batch 1 rewrite; see Open Questions |

---

## B. Implemented Modules — Doc vs Code Gap

Route counts below are minimums from static grep (`Route::get|post|put|patch|delete`); `apiResource` calls add up to 5 more each (e.g. Brand, Category, Tax, Currency admin/tenant surfaces). Full endpoint-by-endpoint verification is Batch 2 work; the per-doc gaps found so far:

| Module | Doc | Surfaces in code (admin/tenant/vendor/user routes ≥) | Gaps found |
|---|---|---|---|
| Auth | `auth.md` ✅ banner | 13/12/12/17 | Template ordering; verify token/refresh endpoints listed match route files |
| Admin | `admin.md` | 18/–/–/– | No status banner; verify ACL keys vs `Modules/Admin/config/acl.php` |
| User | `user.md` | 12/11/–/5 | No status banner; has `tenant_acl.php` — tenant surface must be documented |
| Tenant | `tenant.md` | 22/12/–/3 | No status banner; doc also covers TenantAdmin — keep explicit cross-ref |
| TenantAdmin | via `tenant.md` | 19/14/–/– | No dedicated doc; matrix must map folder → `tenant.md` (done) |
| Vendor | `vendor.md` ✅ banner | 37/11/15/5 | Largest surface; verify tenant-vendor state machine endpoints + dual-scope statements against code |
| VendorAdmin | `vendor-admin.md` ✅ banner | 18/–/13/– | Ships `vendor_acl.php` — document vendor-side permission keys |
| Area | `area.md` | 12/9/9/9 | No status banner; vendor surface exists — confirm doc covers it |
| Currency | `currency.md` ✅ banner | 8/3/2/2 | Uses raw `Route::` (no apiResource); counts near-exact |
| Tax | `tax.md` ✅ banner | 3+5/2+5/2/2 | apiResource on admin+tenant; verify endpoint list |
| Core | `core.md` | 19/11/–/7 | No status banner; only 6 sections — thin vs template |
| Brand | `brand.md` ✅ banner | 3+5/1+5/2/2 | Also ships `vendor_acl.php` — vendor read surface documented? |
| Category | `category.md` ✅ banner | 4+5/3+5/3/3 | Quality template; verify tree endpoints |
| FAQs | `faqs.md` ✅ banner | 6/3/4/4 | Verify vendor surface coverage |
| ContactMessage | `contact-message.md` | 6/4/–/3 | No status banner; int-backed `ContactMessageStatus` — confirm doc cites int values |
| SupportTicket | `support-ticket.md` | 5/4/–/3 | No status banner; int-backed status/priority/visibility enums — confirm |
| Notification | `notification.md` | 13/8/–/8 | No status banner; mark "Active (infra)" |

**Systemic doc-vs-code checks for Batch 2** (apply per module): enum backing (int vs string), ACL keys vs the three per-module ACL files, apiResource-expanded endpoint lists, vendor dual-scope statements, 404-not-403 rule presence.

---

## C. Scaffolded / Planned Modules — Spec Completeness Scores

Scored 1–5 on the prompt rubric (business purpose, scoping per guard, data model, state machines, dependencies, acceptance criteria, events/notifications, cross-links). First-pass scores from structural review (length, sections, banner); Batch 3 refines.

**Status legend:** `S+` scaffolded with migrations/models · `S` scaffolded empty folder · `P` planned (no folder)

| Module | Doc | Status | Score | Biggest gap |
|---|---|---|---|---|
| Product | product.md | S+ (10 mig, 6 models) | 4 | Vendor-admin submission/approval stories thin |
| Inventory | inventory.md | S+ (6 mig) | 4 | Race-condition acceptance criteria present; needs per-guard scoping table |
| Order | order.md | S+ (5 mig) | 4 | Cross-vendor order split scenarios missing |
| Payment | payment.md | S+ (4 mig) | 4 | Webhook replay/idempotency edge cases partial |
| Shipping | shipping.md | S+ (6 mig) | 4 | Vendor-managed shipment scoping unclear |
| Review | review.md | S+ (7 mig) | 4 | Moderation state machine needs per-actor matrix |
| Loyalty | loyalty.md | S+ (5 mig) | 4 | KPIs/reports absent |
| SEO | seo.md | S+ (2 mig) | 3 | Acceptance criteria missing |
| FlashSale | flash-sale.md | S+ (3 mig) | 3 | Stock-limit race rules incomplete |
| Coupon | coupon.md | S+ (5 mig) | 3 | Re-validation-at-checkout rule must be explicit |
| Cart | cart.md | S+ (2 mig) | 3 | Price snapshot rules thin |
| Return/RMA | return.md ↔ `OrderReturn` | S+ (3 mig) | 3 | Doc/folder name mismatch; refund linkage |
| Storefront | storefront.md | S+ (5 mig) | 3 | Public-in-user-api surface rules missing |
| GiftCard | gift-card.md | S+ (3 mig) | 3 | Liability/expiry accounting rules |
| Promotion | promotion.md | S+ (4 mig) | 3 | Overlap with Coupon/FlashSale undefined |
| PriceList | price-list.md | S+ (4 mig) | 3 | Tier resolution order vs Pricing module |
| Webhook | webhook.md | S+ (2 mig) | 3 | Signature/replay spec good; needs actor matrix |
| Refund | refund.md | S+ (4 mig, 0 models) | 3 | Models missing in scaffold; partial-refund math |
| Commission | commission.md | S+ (3 mig) | 3 | Per tenant-vendor rate precedence undefined |
| SettlementPayout | settlement-payout.md | S+ (4 mig) | 3 | Settlement period/holdback rules |
| ShippingProvider | shipping-provider.md | S+ (4 mig) | 3 | Carrier credential storage rules |
| CMS | cms.md | S+ (8 mig) | 3 | Only 5 sections; largest scaffold with thinnest doc structure |
| Banner | banner.md | S+ (2 mig) | 3 | Placement/scheduling acceptance criteria |
| AuditLog | audit-log.md | S+ (1 mig) | 3 | What-must-be-logged catalog incomplete |
| StoreCreditWallet | store-credit-wallet.md | S+ (3 mig) | 3 | Duplicate `Wallet` folder unresolved |
| Reports | reports.md | S+ (1 mig) | 2 | Duplicate `Reports` folder unresolved |
| Pricing | pricing.md | S+ (1 mig) | 2 | Resolution order (flash → tier → regular) not spec'd as invariant |
| ProductVariant | product-variant.md | S+ (2 mig) | 2 | Attribute model undefined |
| Wishlist | wishlist.md | S+ (2 mig) | 2 | Thin overall (87 lines) |
| Branch | branch.md | S (empty) | 2 | P0/P1 priority but no data model |
| Settings | settings.md | S (empty) | 2 | P0/P1 priority; 73 lines only |
| Dashboard | dashboard.md | S (empty) | 2 | 74 lines; no per-actor KPIs |
| Search | search.md | S (empty) | 2 | 73 lines; engine choice open |
| MarketplaceOperations | marketplace-operations.md | S (empty) | 2 | P1 but 82 lines; core marketplace flows undocumented |
| MediaUpload | media-upload.md | S (empty) | 2 | 5 sections only |
| ImportExport | import-export.md | S (empty) | 2 | 5 sections only |
| Wallet | — (covered by store-credit-wallet.md?) | S (empty) | 1 | No doc; duplicate of StoreCreditWallet? |
| Reports | — | S (empty) | 1 | No doc; duplicate of Reports? |
| RecommendationEngine | recommendation-engine.md | S (empty) | 2 | P3 — candidate for **Deferred** status |
| Address | address.md | **P** (no folder) | 2 | P0/P1 gap; 75 lines; no folder yet |

---

## D. Missing Documentation

1. **Vendor onboarding / tenant-vendor approval workflow** — partially inside `modules/vendor.md`; no `workflows/vendor-onboarding.md`. High priority (core marketplace flow, implemented in code).
2. **Vendor-admin actor stories** absent or thin in commerce module docs (Product, Order, Inventory, Shipping, Settlement) — required per prompt Phase 4.
3. **`marketplace-operations.md` depth** — 82 lines for a P1 module that defines the marketplace operating modes.
4. **Workflow status banners** — `order-checkout.md`, `payment-flow.md`, `notification-flow.md` have banners; `product-catalog.md` (references unbuilt Product), `authentication.md`, `customer-management.md`, `tenant-management.md`, `user-management.md` do not.
5. **Spec-kit alignment map** — no table mapping `specs/001`–`016` to `documentation/modules/*.md` / `planning/*.md`. Suggested location: `planning/00-index.md`.
6. **`modules_statuses.json`** missing `Reports` and `StoreCreditWallet` entries (code-side, but docs should flag it).
7. **No `_MODULE-TEMPLATE.md`** — created in this batch.
8. **TenantAdmin** has no dedicated doc (intentional — `tenant.md`); the matrix now states this explicitly.

---

## Priority Fixes

| Priority | Fix | Batch |
|---|---|---|
| P0 | README postman links broken (filenames) | ✅ Batch 1 |
| P0 | ai-context.md guards/modules tables wrong (agents consume this) | ✅ Batch 1 |
| P0 | 4-status Module Status Matrix (Scaffolded ≠ Planned) | ✅ Batch 1 |
| P1 | api-reference endpoint counts re-verified via `route:list` | Batch 2 |
| P1 | 16 module docs → template, code-verified | Batch 2 |
| P1 | Business briefs for P0/P1 planned modules (Branch, Settings, MarketplaceOperations first — Address folded into User) | Batch 3 |
| P2 | Sanctum cleanup in planning/04, planning/09, workflows/authentication, workflows/user-management | Batch 4 |
| P2 | Workflow banners + vendor-onboarding workflow doc | Batch 4 |
| P2 | project-overview phase-mapping note (0–8 ↔ 0–14) | Batch 4 |

---

## Open Questions — Resolutions (product owner, 2026-07-03)

1. ~~`Modules/Reports` vs `Modules/CommerceReport`~~ — **RESOLVED: `Reports` is canonical.** The `CommerceReport` folder was removed; `Reports` received a full nwidart scaffold (module.json, providers, route stubs) and owns the `commerce_report_snapshots` migration. `modules_statuses.json` and `config/modules.php` updated.
2. ~~`Modules/Wallet` vs `Modules/StoreCreditWallet`~~ — **RESOLVED: `Wallet` is canonical.** `StoreCreditWallet`'s models (`WalletAccount`, `WalletLedgerEntry`, `WalletHold`), filters, and 3 migrations were moved into `Modules/Wallet` (namespaces rewritten to `Modules\Wallet`); `StoreCreditWallet` deleted. Doc renamed `store-credit-wallet.md` → `wallet.md`.
3. ~~Constitution amendment~~ — **RESOLVED: amended to v1.1.0** (2026-07-03). Principle IV now states **four** JWT guards including `vendor-api`, requires `config/vendor_acl.php` for vendor surfaces, and mandates dual scoping. `AGENTS.md` updated to match.
4. ~~`Subscription` module~~ — **RESOLVED: IN the roadmap** (product owner, 2026-07-03). Planned — P2, Phase 13. `modules/subscription.md` created with full business brief; matrix row added; restored to the ai-context phase list.
5. ~~`Address` module~~ — **RESOLVED: folded into User (not a module).** `modules/address.md` deleted; ownership note added to `modules/user.md` (user addresses in User, branch addresses in Tenant, vendor addresses in Vendor, immutable `order_addresses` snapshots planned in Order). Matrix row removed.
6. **Canonical phase scheme** — recommend declaring roadmap 0–14 canonical and adding a mapping table to project-overview's 0–8 summary. Confirm before Batch 4 rewrites.
