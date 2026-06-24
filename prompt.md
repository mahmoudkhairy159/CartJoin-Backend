# Task: Audit & Centralize Localization of All Response and Exception Messages

## Context

This is a Laravel 12 modular monolith (`nwidart/laravel-modules`). The canonical shared lang file lives at:

- `Modules/BaseModule/lang/en/app.php`
- `Modules/BaseModule/lang/ar/app.php`

Referenced via `__('basemodule::app.<key>')`.

There is also a legacy/duplicate lang file at:

- `resources/lang/en/app.php`
- `resources/lang/ar/app.php`

Referenced via `__('app.<key>')`.

`BaseFormRequest` already correctly uses `__('basemodule::app.validation-error-message')`.  
`BaseController` currently uses `__('app.*')` — the wrong (legacy) location.

---

## Goals

### 1. Audit All Hardcoded or Non-Localized Messages

Scan **all** of the following for raw string messages that are NOT using `__()`:

- `Modules/*/App/Http/Controllers/**/*.php`
- `Modules/*/App/Services/**/*.php`
- `Modules/*/App/Contracts/**/*.php` (interface docblocks are fine, but any `throw` messages)
- `Modules/*/App/Http/Requests/**/*.php`
- `app/Traits/ApiResponseTrait.php`
- `app/Exceptions/`

For each hardcoded string found, note:
- The file path and line number
- The raw string value
- The appropriate `basemodule::app.*` key it should use (or a new key to add)

---

### 2. Fix `BaseController` to Use the Canonical Lang File

`Modules/BaseModule/App/Http/Controllers/BaseController.php` currently calls `__('app.*')`.  
Change **all** `__('app.*')` calls in that file to `__('basemodule::app.*')`.

Also verify every message method (`createdMessage`, `updatedMessage`, `deletedMessage`, `notFoundMessage`, `internalServerErrorResponse`, etc.) maps to a real key in `Modules/BaseModule/lang/en/app.php`.

---

### 3. Consolidate and Clean Up the Lang Files

**Step A — Merge and deduplicate:**

`resources/lang/en/app.php` and `resources/lang/ar/app.php` are near-duplicates of the BaseModule files but **missing** several keys (`blocked-successfully`, `unblocked-successfully`, `uploaded-successfully`, `upload-failed`, `restored-successfully`, `force-deleted-successfully`, `reordered-successfully`, `activated-successfully`, `deactivated-successfully`, `status-updated-successfully`).

- Copy any keys that exist **only** in `resources/lang/` into `Modules/BaseModule/lang/` (both `en` and `ar`)
- After migration, **delete** the content of `resources/lang/en/app.php` and `resources/lang/ar/app.php` and replace them with a single line that re-exports the BaseModule lang file (or leave a comment pointing to the canonical source), so there is **one source of truth**

**Step B — Review and enhance existing keys:**

Review `Modules/BaseModule/lang/en/app.php` and `Modules/BaseModule/lang/ar/app.php` for:
- Duplicate keys (same key repeated)
- Keys that are no longer used anywhere in the codebase (grep before removing)
- Vague or inconsistent phrasing
- Missing common messages that exist in multiple module files as hardcoded strings

**Step C — Add missing structural keys:**

Ensure the following groups are present and complete in both `en` and `ar`:

```
validation      → validation-error-message
crud            → created-successfully, updated-successfully, deleted-successfully,
                  retrieved-successfully, imported-successfully, exported-successfully,
                  restored-successfully, force-deleted-successfully, reordered-successfully
status          → status-updated-successfully, activated-successfully, deactivated-successfully,
                  blocked-successfully, unblocked-successfully
file-upload     → uploaded-successfully, upload-failed
auth            → login-successfully, logout-successfully, password-reset-successfully,
                  password-changed-successfully, otp-sent-successfully, otp-verified-successfully,
                  invalid-otp, expired-otp, token-refreshed-successfully
errors          → something-went-wrong, not-found, unauthorized, unauthenticated, forbidden,
                  too-many-requests
```

Add any missing keys with proper translations in both `en` and `ar`.

---

### 4. Replace All `__('app.*')` Calls With `__('basemodule::app.*')`

Across the entire `Modules/` and `app/` directories, replace every occurrence of `__('app.` with `__('basemodule::app.` — **only where the key exists in BaseModule lang file**.

For any `__('app.*')` call where the key is module-specific (not shared), leave it in the module's own lang file (`Modules/{Module}/lang/`) and use the module's namespace instead.

---

### 5. Ensure Requests Use `BaseFormRequest`

Every Form Request under `Modules/*/App/Http/Requests/**/*.php` must extend `Modules\BaseModule\App\Http\Requests\BaseFormRequest` (not `Illuminate\Foundation\Http\FormRequest` directly), so the centralized `failedValidation` with `basemodule::app.validation-error-message` is inherited automatically.

Scan for any request that still extends `FormRequest` directly and update the `extends` clause.

> **Do not change `rules()`, `messages()`, or `attributes()` in any request** — only fix the `extends` and remove any redundant `failedValidation` override that duplicates `BaseFormRequest`'s implementation.

---

### 6. Verify Module-Specific Lang Files Are Not Shadowing BaseModule

Some modules may have their own `lang/en/app.php` or `lang/ar/app.php`. If a module's lang file duplicates a key already in BaseModule, remove the duplicate from the module and use `__('basemodule::app.*')` instead. Only keep module-specific keys in the module's own lang file.

---

## Execution Order

1. **Audit first** — produce a full list of issues before making any changes.
2. **Fix BaseController** (`__('app.*')` → `__('basemodule::app.*')`).
3. **Consolidate lang files** — merge, deduplicate, add missing keys.
4. **Replace all `__('app.*')`** across the codebase.
5. **Fix `extends` in all Form Requests**.
6. **Remove module-level duplicates** of BaseModule lang keys.
7. **Final pass** — grep for any remaining hardcoded strings in response messages and exception throws.

---

## Constraints

- Use `declare(strict_types=1);` in all PHP files touched.
- Do NOT change business logic, validation rules, or response structure — only message strings.
- Do NOT remove any lang key without first confirming it is unused (grep the entire codebase).
- Arabic translations must be reviewed for correctness, not just copied.
- Follow existing key naming convention: `kebab-case` with grouping prefix where helpful.
- All keys must exist in **both** `en` and `ar` files.
