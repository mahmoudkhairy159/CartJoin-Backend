# [BUG] Action tracking registers model listeners twice

**Module:** Core
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Traits/TracksUserActionsTrait.php:9-22`
- `Modules/Core/App/Traits/TracksUserActionsTrait.php:35-40`

**Related code:**
- `vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:309-330`
- `vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:344-380`

**Related documentation:**
- `.specify/memory/constitution.md:91-105`
- `documentation/modules/core.md:30-40`

**Related specs:**
- `specs/022-core-audit/spec.md` — did not audit the shared action trait

## Description

`TracksUserActionsTrait` defines the conventional `bootTracksUserActions()` method and also overrides `boot()` to call it manually after `parent::boot()`. Laravel's parent `Model::boot()` already invokes every conventional trait boot method through `bootTraits()`. Every consuming model therefore registers duplicate creating and updating callbacks.

## Evidence

- The trait's `boot()` calls `parent::boot()` then `static::bootTracksUserActions()`.
- Laravel's local framework source shows `parent::boot()` calls `static::bootTraits()` and invokes `bootTracksUserActions()`.
- Repo-wide usage includes Admin, Tenant, TenantAdmin, Product, Category, Brand, Coupon, FlashSale, Tax, Faqs, and Settings models.

## Expected behavior

Each model lifecycle event runs one action-tracking listener.

## Actual behavior

Creating/updating listeners are attached twice for every model using the trait, performing duplicate guard resolution and relation association on every write.

## Why it matters

The current assignments are mostly idempotent, but the shared trait silently doubles lifecycle work across high-write commerce models and makes any future side effect in the callback execute twice.

## Root cause

The trait combines Laravel's conventional trait boot hook with a legacy manual boot override.

## Reproduction / Failure scenario

1. Flush/boot a model using `TracksUserActionsTrait`.
2. Inspect its registered creating/updating listeners or instrument `createdBy()->associate()`.
3. Create/update one row; the tracking callback executes twice.

## Suggested direction

Remove the trait's custom `boot()` and keep only `bootTracksUserActions()`. If shared event behavior grows, cover exact invocation count.

## Tests required

- One create invokes tracking exactly once.
- One update invokes tracking exactly once.
- Correct actor types remain associated for all four guards.
- Queue/no-auth writes retain the documented null-actor behavior.

## Affected modules

- Admin, Tenant, TenantAdmin, Product, Category, Brand, Coupon, FlashSale, Tax, Faqs, Settings, and other trait consumers.

## Dependencies / Related findings

- None.

## Recommendation

Fix in the shared trait once; do not patch individual consumers.

## Acceptance criteria

- The conventional trait boot method is registered exactly once per model class.
- Existing created/updated actor values remain unchanged.
- Invocation-count regression coverage exists.

## Resolution

Fixed on 2026-08-14. `TracksUserActionsTrait` no longer defines its own `boot()`,
and the remaining manual model-level `bootTracksUserActions()` call was removed
from `TenantAdmin`.
