# Tasks: ShippingProvider Module — Compliance Audit

**Input**: Design documents from `/specs/048-shipping-provider-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage); this module carries a High-severity missing-capability fix and a High-severity data-integrity fix.

**Organization**: US1 = Vendor Label Creation, US2 = Real Label Generation, US3 = Engineering Hygiene.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `048-shipping-provider-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/ShippingProvider/tests` test suite entry to `phpunit.xml` (currently absent)

---

## Phase 2: US1 — Vendor Label Creation

**Goal**: A Vendor Admin can create labels for their own sub-order shipments, gated by an explicit per-provider opt-in.

- [X] T003 [US1] Write migration `add_vendor_label_purchase_enabled_to_tenant_shipping_providers_table.php`: adds `vendor_label_purchase_enabled` boolean, `default(false)`, correct `down()`
- [X] T004 [US1] Add `vendor_label_purchase_enabled` to `TenantShippingProvider::$fillable`/`$casts`
- [X] T005 [US1] Create `Modules/ShippingProvider/App/Http/Requests/Vendor/ShipmentLabel/StoreVendorShipmentLabelRequest.php`
- [X] T006 [US1] Add `createForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentLabel` to `ShipmentLabelServiceInterface`/`ShipmentLabelService`, reusing `Modules\Shipping`'s `ensureVendorOwnsOrderItems()`/`ensureVendorApproved()` pattern (not re-derived independently) plus a new `vendor_label_purchase_enabled` gate check, throwing distinct exceptions for "not owned/approved" (404) vs. "not enabled by policy" (403-class)
- [X] T007 [US1] Create `Modules/ShippingProvider/App/Http/Controllers/Vendor/ShipmentLabelController.php` (index/store)
- [X] T008 [US1] Create `Modules/ShippingProvider/App/resources/Vendor/ShipmentLabel/{ShipmentLabelResource,ShipmentLabelCollection}.php`
- [X] T009 [US1] Create `Modules/ShippingProvider/config/vendor_acl.php` registering `vendor.shipping-labels.show/create`; register in `ShippingProviderServiceProvider::registerConfig()`
- [X] T010 [US1] Wire real routes in `routes/vendor-api.php` (replacing the empty file) with `auth:vendor-api` + `vendorPermission:<key>` middleware
- [X] T011 [US1] Feature test: dual-scoping 404s (wrong vendor/tenant/unapproved), the policy-flag gate (403-class when disabled, 201 when enabled), in `Modules/ShippingProvider/tests/Feature/VendorShipmentLabelTest.php` (depends on T003-T010)

**Checkpoint**: US1 complete — the documented Vendor label-purchase capability now exists, correctly scoped and policy-gated.

---

## Phase 3: US2 — Real Label Generation

**Goal**: Label creation attempts the tenant's carrier adapter before falling back to manual entry.

- [X] T012 [US2] Add `createLabel(ShipmentLabelRequestDTO $dto): LabelResult` to `Modules/ShippingProvider/App/Contracts/CarrierInterface.php`
- [X] T013 [US2] Implement `ManualCarrier::createLabel()` returning a "not supported" `LabelResult`, preserving today's fallback behavior exactly
- [X] T014 [US2] Update `ShipmentLabelService::createForShipment()` (and the new `createForVendor()` from T006) to resolve the tenant's enabled carrier (reusing `ShippingWebhookService::resolveCarrier()`'s named-binding pattern), call `createLabel()`, and use its result when supported; fall back to request-supplied `label_path`/`tracking_number` otherwise
- [X] T015 [US2] Feature test: adapter-success path populates `label_path`/`tracking_number` from the adapter, not request input; adapter-not-supported/failure path falls back to manual input unchanged, in `Modules/ShippingProvider/tests/Feature/LabelCarrierAdapterTest.php` (depends on T012-T014)

**Checkpoint**: US2 complete — label creation reflects real carrier output whenever one is available.

---

## Phase 4: US3 — Engineering Hygiene

- [X] T016 [P] [US3] Add `declare(strict_types=1);` to `Modules/ShippingProvider/App/Providers/ShippingProviderServiceProvider.php`
- [X] T017 [P] [US3] Add `declare(strict_types=1);` to `Modules/ShippingProvider/App/Providers/RouteServiceProvider.php`
- [X] T018 [P] [US3] Add `declare(strict_types=1);` to `Modules/ShippingProvider/App/Providers/EventServiceProvider.php`
- [X] T019 [US3] Verify with `grep -L "declare(strict_types=1);" Modules/ShippingProvider/App/Providers/*.php` returning empty output (depends on T016-T018)

**Checkpoint**: US3 complete.

---

## Phase 5: Polish & Cross-Cutting Concerns

- [X] T020 [P] Run `./vendor/bin/pint` against all modified/new `Modules/ShippingProvider` files
- [X] T021 Run `specs/048-shipping-provider-audit/quickstart.md` scenarios 1–2 end-to-end
- [X] T022 Correct the stale "Scaffolded — stubs" status banner in `documentation/modules/shipping-provider.md`
- [X] T023 Update `specs/SPEC-KIT-BACKLOG.md` row for `048-shipping-provider-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Depends on `047-shipping-audit`'s dual-scoping fix already being in place (or at minimum specced — this spec calls into that pattern, not a hard code dependency for spec-writing purposes).
- **US2 (Phase 3)**: Independent of US1 — touches `ShipmentLabelService`'s tenant path too, but the Vendor path (T006) is additive so both stories can proceed in parallel with care around merge order.
- **US3 (Phase 4)**: Fully independent.
- **Polish (Phase 5)**: Depends on all desired stories being complete.

---

## Phase 6: Audit findings beyond the issued task list (added during implementation)

Ground-truth pass against `Modules/ShippingProvider/` found the spec pack
drifted from the code in several places. Each recorded as a deviation.

- [X] T024 [deviation] **CarrierInterface shape is entirely different from the
  spec's assumption.** spec.md/plan.md/research.md/data-model.md say the
  contract has `createShipment`/`trackShipment`/`cancelShipment` and prescribe
  adding `createLabel(DTO): LabelResult` (T012-T013). The **actual** contract
  has `getRates`, `purchaseLabel(int,int,int,array): ShipmentLabel`,
  `verifyWebhookSignature`, `normalizeTrackingEvent` — `purchaseLabel` already
  exists and is implemented by `ManualCarrier`. Fix: did NOT invent a parallel
  `createLabel`/DTO/`LabelResult`; wired REQ-048-002 through the **existing**
  `CarrierInterface::purchaseLabel()` (the contract's natural label method),
  preserving the manual fallback (no named binding ⇒ manual upload path runs
  unchanged). T012-T013 marked done with this deviation — no new contract
  method was added.
- [X] T025 [deviation, in-scope tinyint-rule fix] **`TenantShippingProvider.is_active`
  and `ShippingProvider.supports_labels`/`supports_tracking` had forbidden
  `'boolean'` casts.** The columns are `unsignedTinyInteger` (correct); the
  model casts violated the standing "no boolean cast on a tinyint flag" rule
  (same class of bug 047 fixed). Removed all three casts — resources already
  emit `(int)`, filters coerce with `(bool)`, no behavior change.
- [X] T026 [cross-module regression from 047] **`ManualCarrier::normalizeTrackingEvent()`
  returned a string status slug**, fed into `ShipmentEvent.status` /
  `Shipment.status` — which 047 made tinyInt-backed `ShipmentStatus` enum
  casts. Assigning a slug like `'delivered'` raises an uncaught TypeError (raw
  500) on every webhook ingest. Fixed: `normalizeTrackingEvent()` now returns a
  `ShipmentStatus` int value (numeric passthrough + slug map + PENDING
  fallback); `CarrierInterface` docblock updated to require int. The
  ShippingWebhookService body needed no change (the int flows correctly).
- [X] T027 [deviation] **`ensureVendorOwnsOrderItems`/`ensureVendorApproved` are
  `protected` on Shipping's `ShipmentService`** — not directly callable.
  research.md anticipated this ("lightweight DB::table re-check identical in
  shape"). Implemented `ensureVendorOwnsShipment()` (shipment vendor/tenant
  ownership) + `ensureVendorApproved()` (same `TenantVendorStatus::APPROVED->value`
  shape as 047) locally in `ShipmentLabelService`. Same shape, not a literal
  cross-module call (Principle III).
- [X] T028 [deviation] **Label creation is file-upload-based**, not "request
  supplies `label_path`" as the spec framing implies. The manual path uploads a
  `label` file → `label_path` via `UploadFileTrait`; the Vendor request makes
  `label` `sometimes` (not `required`) so the carrier-driven path (no upload)
  remains viable. Documented in `shipping-provider.md`.

## Implementation Strategy

### MVP First

1. Setup → US1 (Vendor label creation) — the missing documented capability; highest business value.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (real label generation) — validate with quickstart.md scenario 2.
4. US3 — Medium severity, can proceed in parallel with either story once Setup is done.
