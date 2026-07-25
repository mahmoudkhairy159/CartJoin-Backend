# Implementation Plan: Review Module — Implementation

**Branch**: `071-review` | **Date**: 2026-07-11 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/071-review/spec.md`

## Summary

Review's 7 models and migrations already match the doc's schema; this plan
adds the full Controller→Service→Repository→Contract stack across
Admin/Tenant/Vendor/User/public surfaces, a new `tenant_settings.
review_auto_approve` column (the doc's claimed column doesn't exist), and
relaxes verified-purchase enforcement to an honest `false` until `Order`
is real — while building every other genuinely independent capability
(moderation, Q&A, vendor replies, rating summaries, photos, voting) for
real now.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist), `UploadFileTrait` (already used elsewhere for file uploads).

**Storage**: MySQL/MariaDB. One new migration: `tenant_settings.review_auto_approve` (boolean, default `false`). No changes to Review's own 7 existing tables.

**Testing**: PHPUnit feature tests under `Modules/Review/tests/Feature` (registered in `phpunit.xml`), including a rating-summary-atomicity test and a vendor dual-scoping test.

**Target Platform**: Existing Laravel API — Admin/Tenant/Vendor/User/public guards.

**Performance Goals**: None targeted beyond standard indexed lookups.

**Constraints**: `is_verified_purchase` must never be set `true` without a real, validated delivered order line — since none exist, it is always `false` in this pass, never fabricated. `ProductRatingSummary` must never drift from its own approved-review data. A Vendor Admin can create at most one reply per review.

**Scale/Scope**: One new migration (tenant_settings column). Full stack for Review's own 7 tables — one Contract pair, multiple Services, multiple Repositories, three new backed enums, ACL configs for four guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-071-004 dual-scopes every Vendor Admin reply (`vendor_id` derived via join + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403.
- **Principle II (Module-First Architecture)** — Full stack for Review's own tables; no cross-module Model reach-through.
- **Principle III (Convention Over Invention)** — New `ReviewStatus` (`pending`/`approved`/`rejected`/`hidden`), `ProductQuestionStatus` (`pending`/`published`/`hidden`), `ReviewVoteType` (`helpful`/`not_helpful`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering `reviews.show/approve/reject/respond/export`, `review_settings.manage`.
- **Principle V (Migration Discipline)** — The new `tenant_settings.review_auto_approve` migration is additive with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor,user}/v1/...` prefixes plus unauthenticated public read endpoints.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the rating-summary atomicity test (the highest-value correctness property in this spec) and the vendor dual-scoping test.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/071-review/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Tenant/database/migrations/
└── 2026_07_11_xxxxxx_add_review_auto_approve_to_tenant_settings_table.php  # NEW

Modules/Review/App/
├── Enums/
│   ├── ReviewStatus.php             # NEW
│   ├── ProductQuestionStatus.php    # NEW
│   └── ReviewVoteType.php           # NEW
├── Contracts/
│   ├── ReviewServiceInterface.php           # NEW — submit(), voteHelpful(), respond()
│   └── ReviewModerationServiceInterface.php # NEW — approve(), reject()
├── Services/
│   ├── ReviewService.php
│   └── ReviewModerationService.php
├── Observers/
│   └── ReviewObserver.php           # NEW — atomic ProductRatingSummary maintenance (REQ-071-003)
├── Repositories/
│   ├── ReviewRepository.php                 # NEW — extends CustomBaseRepository
│   ├── ReviewResponseRepository.php
│   ├── ProductRatingSummaryRepository.php
│   ├── ProductQuestionRepository.php
│   └── ProductAnswerRepository.php
├── Http/
│   └── Controllers/
│       ├── Admin/ReviewController.php
│       ├── Tenant/{ReviewController,ProductQuestionController}.php
│       ├── Vendor/{ReviewResponseController,ProductAnswerController}.php
│       └── User/{ReviewController,ProductQuestionController}.php  # MODIFIED — replaces the stub
├── resources/{Admin,Tenant,Vendor,User}/  # NEW — Resource + Collection
└── Providers/ReviewServiceProvider.php  # MODIFIED — register configs, bind interfaces, register ReviewObserver

Modules/Review/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/Review/routes/{admin,tenant,vendor,user}-api.php  # MODIFIED — wire real routes, public where specified

Modules/Review/tests/Feature/  # NEW — ReviewSubmissionTest, RatingSummaryAtomicityTest, VendorReplyScopingTest, QaTest, PhotoUploadTest, HelpfulVotingTest
```

**Structure Decision**: One new migration in `Tenant` (the missing config
column). Full stack added within `Modules/Review`. `Modules/Review/tests`
must be added to `phpunit.xml`'s testsuites (confirmed not currently
present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
