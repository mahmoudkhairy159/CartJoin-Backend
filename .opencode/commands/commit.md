---
description: Generate a conventional commit message for staged changes
---

Look at the current staged changes using `git diff --staged` and generate a conventional commit message following these rules:

1. Use conventional commit format: `type(scope): description`
2. Types: feat, fix, refactor, docs, test, chore, style, perf, ci, build
3. Scope: the module name (e.g., Driver, Trip, Tenant) or `app` for base app changes
4. Description: concise, imperative mood, lowercase, no period
5. If multiple modules affected, use the primary module as scope
6. Body: optional, only if the change needs explanation beyond the subject line

Examples:
- `feat(driver): add document upload endpoint`
- `fix(trip): resolve status transition race condition`
- `refactor(tenant): extract permission check to middleware`

Do NOT commit — just output the suggested message.

$ARGUMENTS
