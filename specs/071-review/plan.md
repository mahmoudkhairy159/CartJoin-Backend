# Implementation Plan: Review Module — Implementation

**Branch**: `071-review` | **Date**: 2026-08-06 (revised) | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/071-review/spec.md`

## Summary

Review's 7 models and migrations already match the doc's schema. This
plan adds the full `Controller → Service → Repository → Contract` stack
across Admin/Tenant/Vendor/User/public surfaces; a new
`tenant_settings.review_auto_approve` column (the doc's claimed column
doesn't exist); **enforced verified-purchase** against the real
`order_items → orders` (`status = delivered`) data (correcting the prior
draft's false premise that `Order` was unbuilt); the post-delivery
review-request email (new US8) on the real `OrderDelivered` event;
moderation/reply notifications through `Modules/Notification`; atomic
`ProductRatingSummary` maintenance via a bound `ReviewObserver`; vendor
dual-scoped replies; Q&A; photo upload; and helpful voting.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change).

**Primary Dependencies**: `nwidart/laravel-modules`,
`prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters
already exist), `UploadFileTrait` (already used elsewhere for file
uploads), plus the already-real `Order` (`OrderItem`, `OrderStatus`,
`OrderDelivered`) and `Notification` modules.

**Storage**: MySQL/MariaDB. One new migration:
`tenant_settings.review_auto_approve` (boolean, default `false`). No
changes to Review's own 7 existing tables.

**Testing**: PHPUnit feature tests under `Modules/Review/tests/Feature`
(registered in `phpunit.xml`), including a verified-purchase enforcement
test, a rating-summary-atomicity test, a vendor dual-scoping test, and a
post-delivery-reminder idempotency test.

**Target Platform**: Existing Laravel API — Admin/Tenant/Vendor/User/
public guards.

**Performance Goals**: None targeted beyond standard indexed lookups;
the verified-purchase lookup is a single indexed join.

**Constraints**:
- `is_verified_purchase` must be `true` only after the
  `order_items → orders` (`status = delivered`) check passes — never
  fabricated.
- `ProductRatingSummary` must never drift from its own approved-review
  data.
- A Vendor Admin can create at most one reply per review; wrong-scope
  access returns 404, not 403.
- `SendReviewRequestJob` must be idempotent per order.

**Scale/Scope**: One new migration (tenant_settings column). Full stack
for Review's own 7 tables — one Contract pair, multiple Services,
multiple Repositories, three new backed enums, ACL configs for three
guards (admin/tenant/vendor), one queued job + event listener, and
notification wiring through `Modules/Notification`.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-071-001 scopes the
  verified-purchase lookup by resolved `tenant_id` + authenticated
  `user_id`; REQ-071-004 dual-scopes every Vendor Admin reply
  (`vendor_id` derived via join + resolved `tenant_id` +
  `tenant_vendors.approved`); wrong-scope access returns 404, not 403.
- **Principle II (Module-First Architecture)** — Full stack for Review's
  own tables; no cross-module Model reach-through (verification reads
  `order_items`/`orders` via a scoped query, not by reaching into the
  Order model's relations from a controller).
- **Principle III (Convention Over Invention)** — New `ReviewStatus`
  (`pending`/`approved`/`rejected`/`hidden`), `ProductQuestionStatus`
  (`pending`/`published`/`hidden`), `ReviewVoteType`
  (`helpful`/`not_helpful`) backed enums with the full standard helper
  set.
- **Principle IV (Layered Guards and RBAC)** — New
  `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering
  `reviews.show/approve/reject/respond/export`, `review_settings.manage`.
- **Principle V (Migration Discipline)** — The new
  `tenant_settings.review_auto_approve` migration is additive with a
  working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow
  `api/{admin,tenant,vendor,user}/v1/...` prefixes plus unauthenticated
  public read endpoints; names `<surface>-api.<entity>.<action>`.
- **Principle VII (Observability and Testability)** — Feature tests from
  day one, including verified-purchase enforcement, rating-summary
  atomicity, vendor dual-scoping, and the post-delivery reminder
  idempotency. The 3-day-delayed reminder is a queued job, not a
  synchronous request-time send.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/071-review/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/api-contracts.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
Modules/Tenant/Database/migrations/
└── 2026_08_06_xxxxxx_add_review_auto_approve_to_tenant_settings_table.php  # NEW

Modules/Review/App/
├── Enums/
│   ├── ReviewStatus.php             # NEW
│   ├── ProductQuestionStatus.php    # NEW
│   └── ReviewVoteType.php           # NEW
├── Contracts/
│   ├── ReviewServiceInterface.php           # NEW — submit() (verified-purchase), voteHelpful(), respond(), askQuestion(), answerQuestion(), uploadImage()
│   └── ReviewModerationServiceInterface.php # NEW — approve(), reject(), publishQuestion()
├── Services/
│   ├── ReviewService.php
│   └── ReviewModerationService.php
├── Observers/
│   └── ReviewObserver.php           # WIRE — bind + implement atomic ProductRatingSummary maintenance (REQ-071-003)
├── Repositories/
│   ├── ReviewRepository.php                 # NEW — extends CustomBaseRepository; verified-purchase lookup helper
│   ├── ReviewResponseRepository.php
│   ├── ProductRatingSummaryRepository.php
│   ├── ProductQuestionRepository.php
│   └── ProductAnswerRepository.php
├── Listeners/
│   └── QueueReviewRequestListener.php       # NEW — on OrderDelivered → dispatches SendReviewRequestJob (3-day delay)
├── Jobs/
│   └── SendReviewRequestJob.php             # NEW — idempotent per order; skips reviewed lines
├── Events/  (ReviewPublished.php exists)
│   ├── ReviewSubmitted.php                  # NEW — for the Tenant-Admin notification
│   ├── ReviewModerated.php                  # NEW — approve/reject outcome → reviewer
│   └── ReviewReplied.php                    # NEW — vendor/tenant reply → reviewer email
├── Http/
│   └── Controllers/
│       ├── Admin/ReviewController.php
│       ├── Tenant/{ReviewController,ReviewSettingController,ProductQuestionController}.php
│       ├── Vendor/{ReviewResponseController,ProductAnswerController}.php
│       └── User/{ReviewController,ProductQuestionController}.php  # MODIFIED — replaces the stub
├── resources/{Admin,Tenant,Vendor,User}/  # NEW — Resource + Collection
└── Providers/
    ├── ReviewServiceProvider.php  # MODIFIED — register configs, bind interfaces, register ReviewObserver, register listener
    └── EventServiceProvider.php   # MODIFIED — wire OrderDelivered → QueueReviewRequestListener; domain events → notification listeners

Modules/Review/config/
├── acl.php           # NEW
├── tenant_acl.php    # NEW
└── vendor_acl.php    # NEW

Modules/Review/routes/{admin,tenant,vendor,user}-api.php  # MODIFIED — wire real routes, public where specified

Modules/Review/tests/Feature/  # NEW — ReviewSubmissionTest (verified-purchase), RatingSummaryAtomicityTest, VendorReplyScopingTest, QaTest, PhotoUploadTest, HelpfulVotingTest, ReviewRequestReminderTest
```

**Structure Decision**: One new migration in `Tenant` (the missing
config column). Full stack added within `Modules/Review`, including a
queued job + event listener for the post-delivery reminder. The module
already has an `EventServiceProvider`; it is extended rather than
duplicated. `Modules/Review/tests` must be added to `phpunit.xml`'s
testsuites (confirmed not currently present).

**Dependency note**: `OrderDelivered` is the event class listened to;
Review does not depend on Order's internal Service layer — only on the
event contract and the `order_items`/`orders` schema (via scoped
queries in the repository), so there is no coupling to Order's
internals.

## Complexity Tracking

*No Constitution Check violations requiring justification.*

## Revision Note (2026-08-06)

The 2026-07-11 plan asserted `Order` was unbuilt and relaxed
verified-purchase accordingly. Direct inspection of `Modules/Order`
disproved that premise; this plan restores verified-purchase as an
enforced requirement and adds the post-delivery reminder + notifications
that the false premise had suppressed. See `research.md` R2 (retracted)
and R6–R8.
