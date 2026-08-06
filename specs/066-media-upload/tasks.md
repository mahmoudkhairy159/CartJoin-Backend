# Tasks: MediaUpload

## Phase 1: Foundation

- [x] T001 Replace the scaffold configuration and add quota, TTL, disk, MIME, and variant settings.
- [x] T002 Add the reversible tenant-scoped media migration and MediaStatus enum.
- [x] T003 Add the Media model, repository, service contract, service binding, and tenant/vendor-scoped repository queries.

## Phase 2: Upload lifecycle

- [x] T004 Add quota-gated presign and registration requests/controllers using Core's presigned service.
- [x] T005 Add MIME/content inspection, owner morph validation, API resources, and registration dispatch.
- [x] T006 Add queued GD variant generation with deterministic ready/failed transitions.
- [x] T007 Add orphan sweep job and hourly schedule.

## Phase 3: Surfaces and authorization

- [x] T008 Add admin, tenant, vendor, and user controllers/routes with guard and permission middleware.
- [x] T009 Add ACL catalogs and ensure vendor workspace middleware protects vendor routes.
- [x] T010 Register the MediaUpload test suite in phpunit.xml; test execution remains pending explicit confirmation.

## Phase 4: Documentation and verification

- [x] T011 Rewrite documentation/modules/media-upload.md to remove duplicate ownership claims and describe the implemented registry flow.
- [x] T012 Update the module status/backlog entry to reflect implementation state.
- [x] T013 Perform static/read-only verification and report that tests were not run unless separately authorized.
