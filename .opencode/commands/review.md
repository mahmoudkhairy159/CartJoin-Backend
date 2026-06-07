---
description: Review changed PHP files for project convention violations
agent: code-reviewer
subtask: true
---

Review the recently changed PHP files in this project against the project-specific conventions defined in AGENTS.md and CLAUDE.md.

Focus on:
1. No raw `response()->json()` — must use ApiResponseTrait
2. Controller constructor has `request()->merge(['token' => 'true'])` and `Auth::setDefaultDriver()`
3. FormRequest overrides `failedValidation()`
4. No `SoftDeletes` — uses `deleted_by_user_at`
5. DI bindings in `register()`, observers in `boot()`
6. `$fillable` excludes `created_by`, `updated_by`, `deleted_by_user_at`
7. Resources use `$this->whenLoaded()` and Base/Full/Collection pattern
8. No `env()` outside config files

Check the git diff for changed files and review each one.

$ARGUMENTS
