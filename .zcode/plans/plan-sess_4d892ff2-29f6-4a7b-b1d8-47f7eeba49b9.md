## DATA-001 Fix: Prevent in-use role deletion from orphaning admins

### Problem
`admins.role_id` is an indexed soft reference with **no foreign key**. `RoleService::deleteOne()` blocks only `Role::SUPER_ADMIN_ID` (id 1). Deleting any *other* in-use role leaves dangling `role_id` values on assigned admins, who then silently lose all permissions (`Admin::hasPermission()` returns false when `role` is null). This can lock operators out and corrupt referential integrity.

### Contract decision: REJECT (not atomic-reassign)
The gap allows either "reject" or "atomic reassign". I'm choosing **reject** because:
- The sibling finding **SEC-002** ("Admin mutations permit super-admin takeover") explicitly reserves privilege-ceiling / last-viable-admin / protected-role invariants for a *future* privileged-identity policy that doesn't exist yet. A safe reassignment flow needs that policy to validate the replacement role (an actor shouldn't be able to "reassign" admins to a more-privileged role than they hold). Building reassignment now would either duplicate SEC-002's scope or ship an unsafe reassign.
- Reject cleanly satisfies all three acceptance criteria on its own, with a clear predictable API response.
- Reassignment can be layered on later, on top of SEC-002's policy, without reworking this change.

### Acceptance criteria → how each is met
1. **"No administrator can reference a nonexistent role"** → DB-level FK with `restrictOnDelete()` makes orphaning impossible at the schema layer.
2. **"In-use role removal has an explicit reject-or-atomic-reassign contract"** → Service throws a typed `RoleInUseException` with the assignment count; Controller maps it to a 400 with a clear message. The FK is independent defence-in-depth.
3. **"The database and service independently defend referential and protected-admin invariants"** → FK (DB) + assignment-count guard (service) are two independent barriers. The existing super-admin (id 1) guard stays as a *third*, specialized barrier.

### Files to change

**1. New migration — `Modules/Admin/Database/migrations/2026_08_10_000000_add_role_foreign_to_admins_table.php`**
- `Schema::table('admins', ...)`: define `foreign('role_id')->references('id')->on('roles')->restrictOnDelete()` on the existing `role_id` column. `restrictOnDelete` matches GiftCard's precedent for immutable/must-not-orphan references.
- No data change needed — every existing `role_id` already points at a real role (no current orphans, since nothing could create one before).
- `down()`: `dropForeign('admins_role_id_foreign')`.
- The `role_id` column itself and its existing index are left untouched (the FK adds enforcement, not a new index — though note the FK implicitly creates an index on MySQL/PG; the redundant explicit index is harmless and left in place to avoid a destructive `down()`).

**2. New exception — `Modules/Admin/App/Exceptions/RoleInUseException.php`**
- Empty `extends RuntimeException` marker, mirroring the existing `CannotDeleteSuperAdminRoleException` pattern exactly (typed exception the controller catches by type, not numeric code). Carries the localized message + assignment count.

**3. `RoleService::deleteOne(int $id)` — add assignment guard**
- After the existing `SUPER_ADMIN_ID` guard and `findOneById($id)` lookup, before delegating to the repository:
  - Count admins on the role (`$role->admins()->count()` or `withCount('admins')`). 
  - If count > 0 → throw `RoleInUseException` with a localized message including the count.
- Order of guards: (1) super-admin id 1 → 400; (2) not found → 404 via `findOneById`; (3) in-use → 400 with count; (4) delete succeeds.

**4. `RoleController::destroy(int $id)` — catch the new exception**
- Add a `catch (RoleInUseException $e)` arm returning `$this->messageResponse($e->getMessage(), false, 400)`, placed alongside the existing `CannotDeleteSuperAdminRoleException` catch. Keep the generic-exception fallback last (maps to 404).

**5. Lang strings — `Modules/Admin/lang/en/app.php` + `Modules/Admin/lang/ar/app.php`**
- Add `'cannot-delete-in-use' => 'Cannot delete this role because :count admin(s) are still assigned to it.'` (en) and the Arabic equivalent under the existing `roles` key, right after `cannot-delete-super-admin`.

**6. Tests — `Modules/Admin/tests/Feature/RoleControllerTest.php`**
- **Add** `test_deleting_an_assigned_role_is_rejected()` — create a role, assign one admin to it, attempt delete → assert 400, message, role + admin rows unchanged. (Acceptance criterion 1 & 2: "rejected without changing role or admin rows".)
- **Add** `test_deleting_unassigned_non_super_admin_role_still_succeeds()` — distinct from the existing `test_deleting_non_super_admin_role_succeeds` (which uses an unassigned role); this makes the "unassigned → succeeds" contract explicit alongside the new "assigned → rejected" test. (If the existing test already covers this cleanly, I'll keep just one to avoid redundancy — will decide during implementation.)
- The existing `test_deleting_super_admin_role_is_rejected_by_service` stays green unchanged.

### What is NOT changed (zero behavior regression)
- The super-admin (id 1) guard, its message, and its 400 status are unchanged.
- List/show/store/update/dropdown endpoints untouched.
- The `Admin::hasPermission()` / `permissions()` logic untouched.
- No new endpoints, permissions, or ACL keys.
- No reassignment endpoint or `reassign_to` parameter (out of scope — deferred to SEC-002).

### Out of scope (deliberately)
- Atomic reassignment flow (depends on SEC-002's privilege-ceiling policy).
- Privilege/last-admin invariants across role CRUD (SEC-002's scope).
- DATA-002 (unknown permission keys) — separate finding.

### Verification
After implementation:
- `php artisan test Modules/Admin/tests/Feature/RoleControllerTest.php` — all existing + new tests pass (run only with your confirmation, per repo rules).
- `./vendor/bin/pint --test` on touched files.
- The gap doc `DATA-001-deleting-an-in-use-role-orphans-admins.md` will be updated to status `resolved` once verified (separate from the code change, and only after tests confirm the fix).