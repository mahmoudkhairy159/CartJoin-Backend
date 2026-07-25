# Tasks: MediaUpload Module — Implementation

**Input**: Design documents from `/specs/066-media-upload/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Media Registration on Upload, US2 = Variant Generation, US3 = Per-Tenant Quota Enforcement, US4 = Orphan Sweeping, US5 = Vendor Dual Scoping.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `066-media-upload` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/MediaUpload/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create migration `Modules/MediaUpload/Database/migrations/2026_07_10_xxxxxx_create_media_table.php`
- [ ] T004 Create `Modules/MediaUpload/App/Enums/MediaStatus.php` — backed enum with the standard helper set
- [ ] T005 Create `Modules/MediaUpload/App/Models/Media.php` with enum cast

---

## Phase 2: US1 — Media Registration on Upload

**Goal**: A registered file's actual content type is always verified server-side.

- [ ] T006 [US1] Create `Modules/MediaUpload/App/Contracts/MediaServiceInterface.php`
- [ ] T007 [US1] Create `Modules/MediaUpload/App/Repositories/MediaRepository.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Implement `MediaService::registerUpload()` — calls Core's `PresignedUploadService` for presigning; sniffs real MIME type from file content, rejects a mismatch
- [ ] T009 [US1] Feature test: a mismatched-extension file is rejected at registration; a correctly-typed file registers successfully as `pending`, in `Modules/MediaUpload/tests/Feature/MimeSniffingTest.php` (depends on T006-T008)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Variant Generation

**Goal**: A successfully processed image has all variants populated with EXIF stripped.

- [ ] T010 [US2] Create `Modules/MediaUpload/App/Jobs/GenerateMediaVariantsJob.php` (queued) — strips EXIF, generates thumb/medium/large variants, transitions `status` to `ready`/`failed`
- [ ] T011 [US2] Feature test: a successfully processed image has all three variant URLs populated and no EXIF/GPS metadata remaining; a failed generation transitions to `failed`, never left `pending` forever, in `Modules/MediaUpload/tests/Feature/VariantGenerationTest.php` (depends on T010)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Per-Tenant Quota Enforcement

**Goal**: A tenant can never exceed its configured storage quota via a new upload.

- [ ] T012 [US3] Implement `MediaService::checkQuota()` — called before presigning, rejects with a specific reason if the incoming file would exceed the tenant's configured limit
- [ ] T013 [US3] Add `mediaupload.default_quota_bytes` (per-tenant, overridable) to `Modules/MediaUpload/config/config.php`
- [ ] T014 [US3] Feature test: a tenant near its quota is rejected before any presigned URL is generated, in `Modules/MediaUpload/tests/Feature/QuotaEnforcementTest.php` (depends on T012-T013)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Orphan Sweeping

**Goal**: An abandoned upload is eventually cleaned up automatically.

- [ ] T015 [US4] Create `Modules/MediaUpload/App/Jobs/SweepOrphanedMediaJob.php` (scheduled) — deletes `pending`, unattached `Media` rows past a configurable TTL, plus their underlying stored files
- [ ] T016 [US4] Feature test: a `pending` unattached row past its TTL is removed; a `ready`/attached row is untouched, in `Modules/MediaUpload/tests/Feature/OrphanSweepTest.php` (depends on T015)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Vendor Dual Scoping

**Goal**: A Vendor Admin's media operations never cross vendor or tenant boundaries.

- [ ] T017 [US5] Add dual-scoping (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`) to the Vendor-guard media controller
- [ ] T018 [US5] Feature test: a Vendor Admin's request for another vendor's media returns 404, not 403, in `Modules/MediaUpload/tests/Feature/VendorScopingTest.php` (depends on T017)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T019 Create `Modules/MediaUpload/config/{acl,tenant_acl,vendor_acl}.php` registering `media.show`/`media.upload`/`media.delete`/`media.quota-config`/`media.abuse-takedown`
- [ ] T020 Register configs + bind `MediaServiceInterface` in `MediaUploadServiceProvider`
- [ ] T021 Create `Modules/MediaUpload/App/Http/Controllers/{Admin,Tenant,Vendor}/MediaController.php` and replace the `User/MediaController` stub with real endpoints; wire all four route files
- [ ] T022 Create `Modules/MediaUpload/App/resources/{Admin,Tenant,Vendor,User}/Media/*Resource*.php`
- [ ] T023 Feature test: guard + permission matrix across all four surfaces, in `Modules/MediaUpload/tests/Feature/MediaControllerTest.php` (depends on T019-T022)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T024 [P] Run `./vendor/bin/pint` against all new `Modules/MediaUpload` files
- [ ] T025 Run `specs/066-media-upload/quickstart.md` scenarios end-to-end
- [ ] T026 Correct `documentation/modules/media-upload.md`: remove the `UploadSession`/`ImportJob`/`ImportRowError`/`ExportJob` duplicate-ownership content, keeping only the real media-registry scope; update the stale "Scaffolded" status banner
- [ ] T027 Update `specs/SPEC-KIT-BACKLOG.md` row for `066-media-upload` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — registration underlies everything.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US1 (quota check gates registration/presigning).
- **US4 (Phase 5)**: Depends on US1 (sweeps rows US1 creates).
- **US5 (Phase 6)**: Depends on US1.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (registration + MIME sniffing) → US2 (variant generation) — the core.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (quota) → US4 (orphan sweep) → US5 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenarios 3–4; this closes out MediaUpload end to end.
