# Implement `024-notification-audit`

## Goal

Implement the issued Notification compliance audit in
`specs/024-notification-audit/` using GitHub Spec Kit, merge the completed work
into `master`, then update the relevant `documentation/` files and
`specs/SPEC-KIT-BACKLOG.md`.

This is an explicitly human-authorized `/speckit.implement` run for one module.
Do not rerun `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues`; those stages are complete and
issues #44–#55 already exist.

## Read first, in precedence order

1. `.specify/memory/constitution.md`
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` and `CLAUDE.md`
4. The complete `specs/024-notification-audit/` pack:
   - `spec.md`
   - `plan.md`
   - `research.md`
   - `data-model.md`
   - `contracts/api-contracts.md`
   - `tasks.md`
   - `quickstart.md`
5. `documentation/modules/notification.md`
6. Existing `Modules/Notification/` implementation and tests
7. The completed `022-core-audit` and `023-area-audit` backlog entries as
   implement-and-merge precedents

Confirm the project's pinned PHP, Laravel, and Composer package versions from
`composer.json` / `composer.lock` before changing behavior. Use Context7 with
those versions if framework or package behavior needs verification. If
Context7 fails, stop and report the configuration problem rather than guessing.

## Required scope

Implement all three requirement groups, including optional REQ-024-003:

### REQ-024-001 — Repository compliance (critical)

- Update
  `Modules/Notification/App/Repositories/NotificationRepository.php` to:
  - extend the project's `CustomBaseRepository`;
  - continue implementing `NotificationRepositoryInterface`;
  - implement `model()` returning `Notification::class`;
  - preserve every existing public method and its behavior;
  - resolve any inherited method-name collision deliberately, without silently
    changing the repository contract.
- Add comprehensive repository regression tests in
  `Modules/Notification/tests/Feature/NotificationRepositoryComplianceTest.php`.

This closes a NON-NEGOTIABLE Constitution Principle II violation. Do not create
an exception or retain the standalone repository design.

### REQ-024-002 — Atomic broadcast writes

- Refactor `NotificationService::sendBroadcast()` so that parent-notification
  creation and every recipient pivot write occur within one
  `DB::transaction()`.
- Dispatch `SendNotificationJob` only after the transaction has committed.
  Never dispatch a queued job while the write transaction is open.
- Preserve successful broadcast behavior and response contracts.
- Add `BroadcastTransactionTest.php` coverage proving:
  - a forced mid-write failure leaves no partial notification/pivot state and
    dispatches no jobs;
  - a successful broadcast persists all rows and dispatches exactly one job per
    recipient.

### REQ-024-003 — Statistics efficiency

- Replace the six independent count queries in Admin
  `NotificationController::statistics()` with one aggregate query.
- Preserve the exact response envelope, keys, values, and status code.
- Add `NotificationStatisticsQueryCountTest.php` proving one aggregate query
  and unchanged statistics values.

## Hard constraints

- Keep zero behavior regression for send, broadcast, list, read, mark-read,
  topic subscription, and all existing API response envelopes.
- Preserve the existing polymorphic recipient isolation through
  `user_type`/`user_id`; do not introduce `tenant_id` into Notification tables.
- Do not change `SendNotificationJob` retry, backoff, circuit-breaker, or
  rate-limiting behavior.
- Do not add a Vendor API surface.
- Do not change Email/SMS/FCM driver behavior except where strictly required by
  the scoped refactor.
- Keep the required flow:
  `Controller → ServiceInterface → Service → RepositoryInterface → Repository → Model`.
- Use strict types, project conventions, minimal comments, and PHPUnit—not Pest.
- Do not modify unrelated modules or overwrite unrelated working-tree changes.
- Do not commit secrets, force-push `master`, or rewrite unrelated history.

## Phase A — Prepare the feature branch

1. Inspect `git status` before doing anything.
2. Preserve unrelated work. If `master` is dirty, do not discard, reset, or
   accidentally include those changes. Stop for human guidance if the changes
   cannot be safely isolated.
3. Fetch and update `master`, then check out or create
   `024-notification-audit` from current `master`.
4. Set `.specify/feature.json` to:

   ```json
   {"feature_directory":"specs/024-notification-audit"}
   ```

5. Run:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

6. Verify all feature checklists are complete. If any are incomplete, stop and
   ask whether implementation should continue.

## Phase B — Execute `/speckit.implement`

Follow `.claude/commands/speckit.implement.md` and
`specs/024-notification-audit/tasks.md` phase by phase:

1. T001 — branch and working-tree verification
2. T002–T003 — repository compliance and regression tests
3. T004–T006 — atomic broadcast transaction and tests
4. T007–T008 — single-query statistics implementation and tests
5. T009–T011 — formatting, quickstart validation, and module documentation

Mark every completed task `[X]` in `tasks.md`. T012 was originally the
issue-creation tracker task; issues already exist, so satisfy it by updating the
backlog to `merged` after the implementation merge. Do not recreate issues.

Follow test-first development where practical. Keep changes focused and review
the diff after each requirement group.

## Validation gates

Before merging, run at minimum:

```bash
./vendor/bin/pint --dirty
php artisan test Modules/Notification/tests
php artisan test --filter=NotificationRepositoryComplianceTest
php artisan test --filter=BroadcastTransactionTest
php artisan test --filter=NotificationStatisticsQueryCountTest
```

Also execute or verify all four scenarios in
`specs/024-notification-audit/quickstart.md`:

1. Repository behavior remains identical after extending
   `CustomBaseRepository`.
2. Failed broadcasts roll back all writes and dispatch no jobs; successful
   broadcasts dispatch only after committed data exists.
3. Statistics retain their payload while using one query.
4. Send/read/topic flows and queued delivery resilience do not regress.

If the module tests are not auto-discovered, verify the Notification suite is
registered in `phpunit.xml`; update it only if genuinely missing and required by
the repository convention.

## Commit and merge workflow

First analyze changed files and propose logical conventional commits. Obtain
human approval before creating commits, as required by the repository workflow
rules. Suitable groups include:

- `🐛 fix(notification): adopt standard repository base`
- `🐛 fix(notification): make broadcast writes atomic`
- `⚡ perf(notification): aggregate notification statistics`
- `✅ test(notification): cover audit requirements`
- `📝 docs(notification): record audit compliance`

After approval:

1. Commit only files belonging to this audit.
2. Push `024-notification-audit`.
3. Update local `master` from `origin/master`.
4. Rebase or merge current `master` into the feature branch if necessary,
   resolve conflicts carefully, and rerun Notification tests.
5. Fast-forward merge into `master` when possible, matching prior audit merges.
6. Push `master`.
7. Never force-push `master`.

If the repository requires a PR, create one targeting `master`, include the
test plan, merge only after checks pass, and return the PR URL.

## Post-merge documentation updates

Perform these after the implementation is present on `master`.

### `documentation/modules/notification.md`

Update the code-verified date and document:

- `NotificationRepository` now extends `CustomBaseRepository`;
- custom polymorphic recipient methods and behavior remain intact;
- broadcast database writes are atomic;
- queued jobs are dispatched only after commit;
- statistics use one aggregate query with the same response contract;
- spec `024-notification-audit` is implemented and merged.

Do not document a Vendor surface or other unimplemented behavior.

### Other `documentation/` files

Inspect `documentation/README.md`, API references, architecture, and dependency
documentation for statements directly made stale by this audit. Update only
real contradictions; avoid unrelated cleanup.

### `specs/SPEC-KIT-BACKLOG.md`

Change the `024-notification-audit` row from `issued` to `merged`. Preserve
issues #44–#55 and add an accurate note containing:

- merge commit SHA;
- repository base-class compliance;
- atomic broadcast writes and post-commit dispatch;
- one-query statistics optimization;
- actual test files/counts and results;
- branch `024-notification-audit`;
- actual merge method.

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`). Closes the Principle II
violation by migrating `NotificationRepository` to `CustomBaseRepository`;
makes broadcast writes atomic with jobs dispatched after commit; reduces
statistics from 6 queries to 1 without changing the payload. `<tests/result>`.
Branch `024-notification-audit`, `<merge-method>`. Issues #44–#55.
```

Ensure T001–T012 are marked `[X]` once the backlog update is complete.

## Definition of done

- [ ] REQ-024-001, REQ-024-002, and REQ-024-003 are implemented.
- [ ] All tasks T001–T012 are checked off.
- [ ] Notification tests pass.
- [ ] Pint passes on touched PHP files.
- [ ] Existing API behavior and queued-delivery resilience are unchanged.
- [ ] `024-notification-audit` is merged and pushed to `master`.
- [ ] Notification documentation reflects the verified implementation.
- [ ] Backlog status is `merged` with real SHA and test results.
- [ ] No unrelated work or secrets are included.

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- a proposed change would violate Constitution Principles I, II, or IV;
- tests reveal an out-of-scope defect requiring material extra work;
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary;
3. exact test and Pint results;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. any remaining risks or blockers.
