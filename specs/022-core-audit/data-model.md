# Phase 1 Data Model: Core Module — Compliance Audit

No new database entities or migrations. This audit only adds interface/service layers around existing entities. Documented here for completeness, per the module's existing entities:

## Existing Entities (unchanged)

| Entity | Fields (unchanged) | Relationships | Tenant-Scoped? |
|--------|---------------------|----------------|----------------|
| `Color` | id, code, title (translatable), timestamps | has many `ColorTranslation` | No |
| `Tag` | id, name (translatable), is_active, timestamps | polymorphic `taggable` | No |
| `CoreConfig` | id, key, value, timestamps | none | No |
| `WorkingHour` | id, workable_type, workable_id, day, timestamps | polymorphic `workable` (Tenant/Vendor/Branch); has many `WorkingHourSlot` | Indirectly via `workable` |
| `WorkingHourSlot` | id, working_hour_id, opens_at, closes_at | belongs to `WorkingHour` | Indirectly via `workable` |

## New Interfaces (code-level contracts, not data entities)

| Interface | Binds To | Purpose |
|---|---|---|
| `CoreConfigServiceInterface` | `CoreConfigService` | Wraps `CoreConfigRepository` for controller consumption (REQ-022-001) |
| `PresignedUploadServiceInterface` | `PresignedUploadService` | Formalizes existing service behind an interface (REQ-022-002) |
| `WorkingHoursServiceInterface` | `WorkingHoursService` | Formalizes existing service behind an interface (REQ-022-003) |

## Permission Catalog Delta

| Key | Surface(s) | Registered In |
|---|---|---|
| `uploads.generate` | admin, tenant | `config/acl.php`, `config/tenant_acl.php` |

No `vendor_acl.php` change — Core has no vendor surface (confirmed during audit).

## State Transitions

None — this audit does not introduce any new lifecycle/state model. `CoreConfig` remains a flat key-value store; `WorkingHour`/`WorkingHourSlot` lifecycle (create/update/delete per workable) is unchanged.
