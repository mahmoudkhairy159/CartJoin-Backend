# Implementation Plan: `024-notification-audit` (Notification compliance audit)

Implementing the human-authorized `/speckit.implement` for `specs/024-notification-audit` — REQ-024-001 (repo compliance, CRITICAL), REQ-024-002 (atomic broadcast, MEDIUM), REQ-024-003 (one-query statistics, optional LOW). All three groups in scope.

## Key verified finding (deviates from spec's "mechanical" assumption)

I empirically tested PHP 8.4 signature compatibility against the real Prettus `BaseRepository` + `CustomBaseRepository` signatures. The migration is **not** the "mechanical, low-risk change" `research.md` assumed — four of five CRUD methods have irreconcilable signatures:

| Existing Notification signature | Prettus/CustomBase signature | Verdict (PHP 8.4) |
|---|---|---|
| `create(array $data): Notification` | `create(array $attributes)` | ✅ compatible (covariant return) |
| `find(int $id, $with=[], $selected=[], $withCount=[]): ?Notification` | `find($id, $columns=['*'])` | ❌ can't narrow `$id` to `int`; must keep `$id` untyped + `$columns` first |
| `update(int $id, array $data): bool` | `update(array $attributes, $id)` | ❌ wrong param order; can't add `: bool` (parent has no return type) |
| `delete(int $id): bool` | `delete($id)` | ❌ can't narrow `$id`; can't add `: bool` |
| `getAll($filters,$with,$selected,$withCount,$perPage): LengthAwarePaginator` | `getAll($filters,$with,$selected,$sortBy,$sortDirection,$withCount): Builder` | ❌ incompatible return + param shape |

**Chosen resolution (user-approved): Realign to Prettus signatures.** This is how every other compliant module in the repo is structured. Custom Notification behavior (eager-loading, translations, polymorphic scoping) is preserved by routing it through Notification-specific method names where the signature can't be reconciled.

## Phase A — Branch & setup

1. `git status` (already clean on `master`). Create `024-notification-audit` from `master`.
2. Set `.specify/feature.json` → `{"feature_directory":"specs/024-notification-audit"}`.
3. `bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks` — verify all artifacts present (spec/plan/research/data-model/contracts/quickstart/tasks all confirmed present).
4. **Register Notification test suite in `phpunit.xml`** (user-approved): add `<testsuite name="Notification"><directory>Modules/Notification/tests</directory></testsuite>` alongside Core/Area/Pricing.

## Phase B — REQ-024-001 / T002–T003 (Repository compliance, CRITICAL)

### B1. `Modules/Notification/App/Contracts/NotificationRepositoryInterface.php`
Realign the 5 CRUD signatures to Prettus-compatible ones; keep all Notification-specific methods (`getUserNotifications`, `markAsRead`, `markAsReadForUser`, `markAllAsRead`, `findForUser`) byte-identical:
- `create(array $data): Notification` — unchanged.
- `find($id, $columns = ['*'], array $with = [], array $selected = [], array $withCount = []): ?Notification` — `$id` untyped, `$columns` kept, Notification optionals appended (verified PASS).
- `update(array $attributes, $id)` — Prettus order, no return type (verified: `: bool` cannot be added since parent declares none).
- `delete($id)` — untyped, no return type (verified PASS).
- **Rename** `getAll(...)` → `listNotifications(array $filters=[], array $with=[], array $selected=[], array $withCount=[], int $perPage=10): LengthAwarePaginator`. The inherited Prettus/CustomBase `getAll` stays available but is not exposed on the interface (no caller uses it via the interface).

### B2. `Modules/Notification/App/Repositories/NotificationRepository.php`
- Change class declaration to `class NotificationRepository extends CustomBaseRepository implements NotificationRepositoryInterface`.
- Add `public function model(): string { return Notification::class; }`.
- Add `protected function fileFields(): array { return []; }` (no file uploads — matches CoreConfigRepository).
- Adapt the 5 CRUD method signatures to the realigned interface (logic unchanged; signatures only). Existing `create`/`find`/`update`/`delete` bodies keep their translations + eager-loading behavior; rename the `getAll` method to `listNotifications`.
- All Notification-specific methods (polymorphic targeting, pivot queries, custom pagination) retained unchanged.

### B3. Caller updates (2 files, internal-only)
- `Modules/Notification/App/Http/Controllers/Admin/NotificationController.php`:
  - `index()` line 84: `$this->notificationRepository->getAll(...)` → `listNotifications(...)` (same args).
  - `update()` line 158: `$this->notificationRepository->update($id, $validated)` → `update($validated, $id)` (Prettus arg order).
  - `find()`/`destroy()` calls: unchanged signature-wise (`find($id, $with, $selected, $withCount)` still valid since `$id` is positional).
- `Modules/Notification/App/Services/NotificationService.php`: `$this->repository->create([...])` — unchanged (create signature unchanged).

### B4. `Modules/Notification/tests/Feature/NotificationRepositoryComplianceTest.php` (new)
Tests pin zero behavior regression: extends-base-class assertion; `create()` with translations returns `Notification` with translation rows; `find()` eager-loads `translations`/`topic`; `listNotifications()` paginates and filters by `channel=database`; `update()`/`delete()` return bool-shaped values; `findForUser`/`markAsReadForUser` polymorphic scoping still resolves for both `User` and `TenantAdmin` recipient types. Uses `RefreshDatabase`, seeds minimal rows directly (no factory dependency).

## Phase C — REQ-024-002 / T004–T006 (Atomic broadcast, MEDIUM)

### C1. `NotificationService::sendBroadcast()`
Restructure so:
1. Collect the per-recipient dispatch payloads into a local array **inside** `DB::transaction()` (parent-notification `create` + every `NotificationUser::create` pivot row all inside the transaction).
2. **After** `DB::transaction()` returns (committed), loop the collected payloads and `SendNotificationJob::dispatch(...)` each — strictly outside the transaction.
No change to `SendNotificationJob` (retries/backoff/circuit-breaker/rate-limit untouched, per hard constraint). Behavior on success is identical; on mid-write failure the whole write phase rolls back and no job dispatches.

### C2. `Modules/Notification/tests/Feature/BroadcastTransactionTest.php` (new)
- **T005 rollback test**: trigger a broadcast where one recipient's pivot write violates the `sys_notif_user_unique` unique key mid-loop; assert 0 rows in `system_notifications`, 0 in `system_notification_users`, 0 `SendNotificationJob` dispatched (use `Queue::fake()` + `Bus::fake()`).
- **T006 success test**: a normal broadcast to N recipients creates 1 notification + N pivot rows and dispatches exactly N jobs; `Queue::assertPushed(SendNotificationJob::class, N)`.

## Phase D — REQ-024-003 / T007–T008 (Statistics, optional LOW)

### D1. `Admin/NotificationController::statistics()`
Replace the 6 `Notification::count()`/`where(...)->count()` calls with one `selectRaw` aggregate:
```php
$row = Notification::query()
    ->selectRaw("
        COUNT(*) AS total,
        SUM(status = 'sent') AS sent,
        SUM(status = 'pending') AS pending,
        SUM(status = 'failed') AS failed,
        SUM(read_at IS NOT NULL) AS `read`,
        SUM(read_at IS NULL) AS unread
    ")->first();
```
Coerce to `int` (MySQL `SUM` returns string/numeric depending on driver); keep the exact `['total','sent','pending','failed','read','unread']` payload keys, order, values, and the `successResponse($stats)` envelope + 200 status.

### D2. `Modules/Notification/tests/Feature/NotificationStatisticsQueryCountTest.php` (new)
Seed a known mix of notifications; `DB::listen` to count queries on `system_notifications*`; assert **exactly 1** aggregate query and that the payload keys/values match the seeded counts.

## Phase E — Polish (T009–T011)

- `./vendor/bin/pint` on every touched `Modules/Notification` PHP file (strict types enforced; new test files get `declare(strict_types=1)`).
- Walk `specs/024-notification-audit/quickstart.md` scenarios 1–4 against the test suite (each scenario maps to a test file above).

## Validation gates (run before commit proposal)

```bash
./vendor/bin/pint --dirty
php artisan test Modules/Notification/tests
php artisan test --filter=NotificationRepositoryComplianceTest
php artisan test --filter=BroadcastTransactionTest
php artisan test --filter=NotificationStatisticsQueryCountTest
```

Also re-run Area + Core suites to confirm no cross-module regression from the `phpunit.xml` edit.

## Commit & merge workflow (will request human approval before committing)

Proposed logical conventional commits (only this audit's files):
1. `🐛 fix(notification): adopt standard repository base` — interface + repository + 2 callers.
2. `🐛 fix(notification): make broadcast writes atomic` — `sendBroadcast` + job post-commit dispatch.
3. `⚡ perf(notification): aggregate notification statistics` — single-query `statistics()`.
4. `✅ test(notification): cover audit requirements` — 3 new test files + `phpunit.xml` registration.
5. `📝 docs(notification): record audit compliance` — `documentation/modules/notification.md`.

After approval: commit → push branch → fetch `master` → fast-forward merge (matching `022`/`023` precedents) → push `master`. No force-push. If a PR is required by repo settings, open one targeting `master` with the test plan.

## Post-merge updates

- **`documentation/modules/notification.md`**: bump code-verified date; document `NotificationRepository extends CustomBaseRepository` (and the deliberate `getAll`→`listNotifications` + Prettus CRUD signature realignment), atomic broadcast writes + post-commit dispatch, one-query statistics, and `024-notification-audit` implemented/merged.
- **`specs/SPEC-KIT-BACKLOG.md`**: change `024-notification-audit` row `issued` → `merged`; add the note with real merge SHA, test files/counts/results, branch, merge method; preserve issues #44–#55.
- **`specs/024-notification-audit/tasks.md`**: mark T001–T011 `[X]`; T012 satisfied by the backlog update.
- Scan `documentation/README.md`, api-reference, architecture, dependency-map for real contradictions only.

## Hard constraints honored

- Flow `Controller → ServiceInterface → Service → RepositoryInterface → Repository → Model` preserved.
- Strict types, `ApiResponseTrait`, PHPUnit (not Pest), minimal comments.
- No `tenant_id` introduced to Notification tables; polymorphic recipient isolation preserved.
- `SendNotificationJob` retry/backoff/circuit-breaker/rate-limit untouched.
- No vendor surface added; no Email/SMS/FCM driver behavior changed beyond what the refactor requires.
- No unrelated module edits; no secrets; no force-push.

## Definition of done

All three REQs implemented; T001–T012 checked; Notification tests pass; Pint clean; API behavior + queued-delivery resilience unchanged; merged to `master`; docs + backlog updated with real SHA and test results.