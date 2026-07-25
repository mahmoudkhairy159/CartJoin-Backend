# Phase 0 Research: Core Module — Vendor Surface

No `NEEDS CLARIFICATION` markers remain in the Technical Context — all three scope-defining ambiguities were resolved during `/speckit.clarify` (session 2026-07-22). This document records the pattern research and design decisions that shape the implementation, grounded in a direct audit of the existing vendor-capable modules (`Product`, `Brand`, `Shipping`) and the Core code refactored under `022-core-audit`.

## Decision: Vendor controllers extend BaseController and delegate to existing service interfaces (no new services)

- **Rationale**: The `022-core-audit` feature already bound `ColorServiceInterface`, `TagServiceInterface`, `CoreConfigServiceInterface`, and `PresignedUploadServiceInterface` in `CoreServiceProvider`. The vendor read endpoints need exactly the capabilities those services expose (`BaseService::getAll()` for paginated Color/Tag lists, `CoreConfigServiceInterface::getWebClientConfigs()` for the general+contacts allowlist, `PresignedUploadServiceInterface::generateSingle()/generateBatch()` for uploads). Mirroring `Modules\Product\App\Http\Controllers\Vendor\ProductController`, each vendor controller extends `BaseModule\App\Http\Controllers\BaseController` and injects only the service interface — Constitution Principle II (Controller → ServiceInterface → Service → Repository → Model) is satisfied with zero new service classes.
- **Alternatives considered**: Creating vendor-specific service classes that wrap the existing ones (rejected — pure pass-through with no vendor-specific logic today; would invent a layer the convention doesn't use and the spec doesn't require).

## Decision: Vendor config read reuses `getWebClientConfigs()` (general + contacts only)

- **Rationale**: Resolved in Clarifications Q3 — vendors see exactly what a storefront client sees. `CoreConfigRepository::getWebClientConfigs()` already returns precisely the `general` + `contacts` sections via `getConfigsBySections()`. Reusing it guarantees the `credentials`, `mobile`, `terms`, and other admin-only sections can never leak to a vendor, because the allowlist is enforced inside the repository method the vendor controller calls.
- **Alternatives considered**: A new `getVendorConfigs()` repository method (rejected — would duplicate the existing `getWebClientConfigs()` section allowlist for no functional difference; violates Principle III).

## Decision: `config/vendor_acl.php` uses the canonical grouped form (Product/Brand/Shipping shape), not the flat Inventory shape

- **Rationale**: Two `vendor_acl.php` shapes exist in the repo. The canonical one (Product, Brand, Shipping) is the grouped tree:
  ```php
  'products' => [
      'name' => 'product::app.acl.vendor_products',
      'sort' => 10,
      'permissions' => [
          ['key' => 'vendor.products.show', 'name' => '...'],
          ...
      ],
  ],
  ```
  The flat shape (Inventory: `'vendor_inventory' => ['inventory.balances.show', ...]`) is an inconsistency flagged during research. Core follows the canonical grouped form with `vendor.<resource>.<action>` keys, since Core is a foundational module others will copy.
- **Alternatives considered**: The flat Inventory shape (rejected — inconsistent with the majority pattern and the Brand module's own comment that the grouped form is canonical).

## Decision: Vendor permission keys are `vendor.colors.show`, `vendor.tags.show`, `vendor.configs.show`, `vendor.uploads.generate`

- **Rationale**: Principle IV uses the `{resource}.{action}` convention; vendor keys observed across the repo are prefixed `vendor.` (e.g. `vendor.products.show`, `vendor.shipments.tracking`). The `uploads.generate` key matches the resource key already registered for the admin/tenant surfaces in `022-core-audit`, so the *resource* is consistent across surfaces (`uploads.generate` for admin/tenant, `vendor.uploads.generate` for vendor). Reads use `.show` to match the existing convention.
- **Alternatives considered**: Reusing the unprefixed `colors.show` / `uploads.generate` keys for vendors (rejected — Brand uses unprefixed keys only because its vendor surface is read-only/shared, but the established convention for a module's own vendor surface is the `vendor.` prefix; mixing would make the vendor ACL catalog inconsistent).

## Decision: Vendor surfaces get their own `resources/Vendor/<Entity>/` resource classes (not reuse of Admin resources)

- **Rationale**: Principle III specifies `resources/{Admin,Tenant,Api}/<Entity>/` organization; the existing vendor modules (Product) ship `resources/Vendor/Product/{ProductResource,ProductCollection}.php`. Even though the vendor Color/Tag payload shape is identical to the Admin one today, surface-specific resources keep the contract decoupled — a future vendor-specific field (e.g. hiding an internal field from vendors) can be made without touching the admin response. The vendor resources are thin mirrors of the Admin `ColorResource`/`TagResource`.
- **Alternatives considered**: Reusing `resources/Admin/Color/ColorResource` directly from vendor controllers (rejected — violates Principle III's surface-scoped resource convention and couples vendor and admin response shapes).

## Decision: Vendor routes live in `Modules/Core/routes/vendor-api.php` under `auth:vendor-api` + `vendorPermission`, no tenant-resolution middleware

- **Rationale**: Resolved in Clarifications Q1 — the platform has no `ResolveVendorTenantMiddleware` and `VendorAdmin` carries no `tenant_id`; building tenant-resolution infra inside Core blurs Core vs platform responsibilities. Core's reference reads are platform-wide (no tenant filtering needed), and the upload endpoint is gated by `vendor.uploads.generate` + model allowlist validation. The route group mirrors `Modules/Product/routes/vendor-api.php` (`Route::prefix('v1')->name('vendor-api.')->group(...)` with per-controller `auth:vendor-api` + `vendorPermission` applied in the controller constructor).
- **Alternatives considered**: Adding an `X-Tenant-ID` header middleware + `TenantVendor::APPROVED` check as part of this feature (rejected per Q1 — deferred to a separate platform-infra spec that all vendor endpoints inherit uniformly, so Core doesn't pioneer a half-standard).

## Decision: Reuse the existing generic presigned-upload key shape (no vendor namespacing)

- **Rationale**: Resolved in Clarifications Q2 — `PresignedUploadService::buildS3Key()` produces `<temp>/<model-dir>/<group-uuid>/<file>`, and `ModelRegistry` has no vendor entries today. The vendor upload endpoint reuses this unchanged, so it is a thin route + permission + Form Request addition. Model-level ownership is enforced by the `model` allowlist in request validation. Vendor-scoped key namespacing (`vendors/{vendorId}/...`) is recorded as a hardening follow-up (Compliance Gaps) requiring `PresignedUploadService` + `ModelRegistry` changes that would affect all four surfaces.
- **Alternatives considered**: Threading `vendor_id` into the S3 key now (rejected — expands the change into the shared upload service used by admin/tenant/user, increasing blast radius beyond this feature's scope; the spec's intent is a thin vendor surface).
