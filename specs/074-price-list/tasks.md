# Tasks: PriceList Module — Implementation (Replanned 2026-08-07)

**Input**: Design documents from `/specs/074-price-list/`
**Prerequisites**: spec.md, plan.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Written, NOT executed (per `AGENTS.md` — owner confirmation required
to run the suite).

**Organization**: REQ-074-001 currency fix, REQ-074-002 user→group resolution,
REQ-074-003 min-quantity gating, REQ-074-004 expiry, REQ-074-005 segment-
leakage prevention, REQ-074-006 user-group CRUD/membership, REQ-074-007 price-
list CRUD/bulk items.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Create branch `074-price-list`; confirm clean tree
- [x] T002 Add `<testsuite name="PriceList">` to `phpunit.xml`
- [x] T003 Create `2026_08_07_080300_add_min_quantity_to_price_list_items_table.php` (nullable, default 1, working `down()`)
- [x] T004 Add `min_quantity` to `PriceListItem::$fillable` + `$casts`
- [x] T005 Delete stray `Modules/PriceList/App/Http/Controllers/User/PriceListController.php`; empty `routes/user-api.php`; confirm `vendor-api.php` stays empty

---

## Phase 2: Contracts & Resolver (REQ-074-001/002/003)

- [x] T006 Modify `PriceListResolverInterface::resolve()` signature: `?int $userId` (was `?int $userGroupId`), add `int $quantity`; update docblock
- [x] T007 Add `PriceListPrice` DTO stays as-is (verify only)
- [x] T008 Add `currency()` BelongsTo relationship on `PriceList` model → `Modules\Currency\App\Models\Currency`
- [x] T009 Fix `PriceListResolver::resolve()`: replace `->where('currency', $currency)` with `whereHas('currency', fn($q) => $q->where('code', $currency))`
- [x] T010 Fix `PriceListResolver::resolve()`: resolve user's group ids from `user_group_members` (tenant-scoped) and apply `whereIn('user_group_id', $ids)` plus the `NULL user_group_id` (tenant-wide) case
- [x] T011 Fix `PriceListResolver::resolve()`: item lookup adds `->where('min_quantity', '<=', $quantity)`
- [x] T012 Feature test: `PriceListResolverTest` — currency match/mismatch, member/non-member, qty below/at threshold, expiry, cross-tenant null, tenant-wide (NULL group) list

---

## Phase 3: Cross-module Pricing Wiring (REQ-074-002, cache correctness)

- [x] T013 `Modules/Pricing/.../Stages/BasePriceStage.php`: pass `$ctx->userId` and `$ctx->quantity` to `resolve()` (was `$ctx->userGroupId`, no quantity)
- [x] T014 `Modules/Pricing/.../PriceResolver.php::displayCacheKey()`: `$segment = $ctx->userId ?? 'guest'` (was `userGroupId`)
- [x] T015 Pricing-side test: `PriceListResolutionWiringTest` — confirm `BasePriceStage` now resolves a group-scoped override end-to-end (no regression to the other 4 stages)

---

## Phase 4: Repositories & CRUD Contracts (REQ-074-006/007)

- [x] T016 Create `UserGroupRepository extends CustomBaseRepository` (model only)
- [x] T017 Create `PriceListRepository extends CustomBaseRepository` (model only)
- [x] T018 Create `PriceListItemRepository extends CustomBaseRepository` (model only)
- [x] T019 Create `UserGroupServiceInterface extends BaseServiceInterface` (`addMembers`, `removeMember`, `getMembers`, `getGroupIdsForUser`)
- [x] T020 Create `PriceListServiceInterface extends BaseServiceInterface` (`syncItems`, `getItems`, `deleteItem`)

---

## Phase 5: Services (REQ-074-006/007)

- [x] T021 `UserGroupService extends BaseService` — override `createOne`/`updateOne` to stamp `tenant_id` from auth; `addMembers`/`removeMember`/`getMembers` (tenant-scoped pivot); `getGroupIdsForUser`
- [x] T022 `PriceListService extends BaseService` — override `createOne`/`updateOne` to stamp `tenant_id` from auth; `syncItems` (bulk upsert on `(price_list_id, variant_id)`); `getItems`/`deleteItem`
- [x] T023 Feature test: `UserGroupServiceTest` — CRUD + membership add/remove/list + cross-tenant isolation
- [x] T024 Feature test: `PriceListCrudTest` + `PriceListItemBulkTest` — CRUD + bulk upsert idempotency + cross-tenant isolation

---

## Phase 6: HTTP Surfaces (REQ-074-005/006/007)

- [x] T025 Create `config/acl.php` (`user_groups.show`, `price_lists.show`) + `config/tenant_acl.php` (all 10 keys per doc)
- [x] T026 Create Form Requests under `Http/Requests/Tenant/{UserGroup,PriceList}/` (`Store/Update*Request`, `AddMembersRequest`, `SyncItemsRequest`) extending `BaseFormRequest`; `tenant_id` never in rules; `user_group_id`/`currency_id` validated tenant-scoped
- [x] T027 Create per-surface resources under `App/resources/{Admin,Tenant}/{UserGroup,PriceList,PriceListItem}/*Resource.php` + `*Collection.php`
- [x] T028 Create `Admin/{UserGroupController,PriceListController}` (read-only, `permission:`, no tenant scoping) + `Tenant/{UserGroupController,PriceListController}` (full CRUD + nested members/items, `tenantPermission:`, lazy `resolvedTenantId()`, `requireTenantOwnership()` → 404)
- [x] T029 Wire `routes/admin-api.php` (read-only user-groups index) + `routes/tenant-api.php` (full user-groups + price-lists + nested members/items); names `<surface>-api.<entity>.<action>`
- [x] T030 `PriceListServiceProvider::registerServices()` — bind `UserGroupServiceInterface`, `PriceListServiceInterface` (+ keep existing `PriceListResolverInterface`); `registerConfig()` merge `acl` + `tenant-acl` (hyphenated key per `024`/`037` fix)
- [x] T031 Feature test: `PriceListControllerTest` — guard + permission matrix (401/403/404/422/200/201) across both surfaces; segment-leakage assertion (no list/group id in resolved-price payloads)

---

## Phase 7: Polish & Docs

- [x] T032 [P] Run `./vendor/bin/pint` on all touched `Modules/PriceList` and `Modules/Pricing` files
- [x] T033 Update `documentation/modules/price-list.md` status banner (Scaffolded → Implemented); note resolved `min_quantity`/currency/user-group gaps; correct "Key Service Methods" to match the new `resolve()` signature
- [x] T034 Update `specs/SPEC-KIT-BACKLOG.md` row for `074-price-list`: replace the false "new PriceListStage mirroring GiftCardStage/LoyaltyStage" note with the corrected "fix existing resolver + build CRUD stack" summary; mark implementation complete
- [x] T035 Mark all tasks `[X]` in this file

---

## Dependencies & Execution Order

- **Phase 1 (Setup)**: No dependencies.
- **Phase 2 (Resolver)**: Foundational — fixes make overrides actually apply.
- **Phase 3 (Pricing wiring)**: Depends on Phase 2 (new contract signature).
- **Phase 4 (Repos/Contracts)**: Depends on nothing structural; can follow Phase 2.
- **Phase 5 (Services)**: Depends on Phase 4.
- **Phase 6 (HTTP)**: Depends on Phase 5.
- **Phase 7 (Polish)**: Last.

## Implementation Strategy

1. **Setup → Resolver fix → Pricing wiring** — the core that makes the feature
   work. STOP and re-read `BasePriceStage` + `PriceResolver` after wiring to
   confirm no regression.
2. **Repos → Contracts → Services → Controllers → Routes → ACL** — the CRUD
   stack, mirroring `FlashSale`.
3. **Tests written throughout, executed only on owner confirmation.**
