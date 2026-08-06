# Implementation Plan: MediaUpload

**Feature**: `specs/066-media-upload/spec.md`
**Date**: 2026-08-06

## Technical decisions

- Laravel 12 modular monolith, strict PHP types, PHPUnit-compatible code.
- One additive `media` migration; no duplicate Core/ImportExport tables.
- Core's `PresignedUploadServiceInterface` is injected into MediaUpload's
  service for quota-gated presigning.
- S3 is the source/variant disk, using Laravel `Storage`; object inspection uses
  disk metadata and a temporary local copy where GD needs bytes.
- Native GD decodes/re-encodes JPEG/PNG/GIF/WebP to strip EXIF. Variant paths
  are deterministic descendants of the source key.
- Repository methods always receive resolved scope IDs from the service;
  controllers never query models directly.
- Admin routes are cross-tenant but still authenticated and permission-gated;
  tenant/vendor/user routes are scoped and return 404 for misses.

## Constitution check

- I: tenant/vendor scope is resolved from guards and the approved vendor
  workspace, never request tenant fields.
- II: all behavior is inside `Modules/MediaUpload`; controllers call the
  service contract and repositories are behind the service.
- III: response, validation, enum, and repository conventions are followed.
- IV: all four surfaces have guard and custom permission middleware.
- V: migration is reversible and uses tiny integers for lifecycle state.
- VI: routes use `api/{surface}/v1` and `<surface>-api.*` names.
- VII: feature/unit coverage is authored, but tests are not run in this turn per
  repository instruction.

## Implementation phases

1. Replace scaffold with config, migration, enum, model, repository, contract,
   service, requests, resources, controllers, and routes.
2. Add queued image processing and scheduled orphan sweeping.
3. Add ACLs, provider bindings, and phpunit suite registration.
4. Add focused feature tests and update the module documentation/status.
5. Perform static/read-only verification; leave test execution to the user.

## Key files

`Modules/MediaUpload/App/Services/MediaService.php`,
`Modules/MediaUpload/App/Repositories/MediaRepository.php`,
`Modules/MediaUpload/App/Jobs/GenerateMediaVariantsJob.php`,
`Modules/MediaUpload/App/Jobs/SweepOrphanedMediaJob.php`, the four route files,
and `Modules/MediaUpload/App/Providers/MediaUploadServiceProvider.php`.
