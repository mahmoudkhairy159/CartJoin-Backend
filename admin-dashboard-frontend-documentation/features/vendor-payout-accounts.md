# Vendor Payout Accounts — Marketplace

## Implementation status

Implemented as a **vendor-scoped tab on the Vendor detail page**
(`src/app/features/vendor-payout-accounts/`), with create/edit in
`VendorPayoutAccountDialogComponent` and verify/unverify as row actions.

**Editing fetches the record before opening the dialog.** `VendorPayoutAccountCollection` masks
`external_account_reference` on every list row (`external_account_reference_masked`); only a
single-record `show` returns it in full. Pre-filling the form from a list row would put a masked
string in a required field and save it back, so the row action calls `show(id)` first and opens the
dialog with that.

`tenant_id` is **required** here — unlike a vendor address, where it is nullable — because a payout
destination is per-(vendor, tenant) and that pair is uniquely constrained. The dialog therefore
carries a tenant picker.

A duplicate pair arrives two ways and both are handled: as a validation error on `vendor_id` from
the form request's composite `Rule::unique`, aliased onto the tenant control (the only half of the
pair the operator can change from a vendor-scoped tab); and as a bare `422` carrying only a message
from `DuplicatePayoutAccountException`, which falls through to the dialog summary.

## Scope

Platform-admin management of vendor bank/settlement destinations for the `admin-api` guard:
full CRUD plus two verification actions. A payout account belongs to exactly one
`(vendor_id, tenant_id)` pair — a vendor approved on two tenants can hold two independent
payout accounts, one per tenant, each independently verifiable. The admin guard is **global
and not tenant-scoped**: no `X-Tenant-ID` header, no cross-tenant filtering restriction —
the admin operator can see and manage every vendor's account on every tenant.

The `external_account_reference` (the actual bank/wallet identifier) is treated as sensitive:
it is encrypted at rest and masked in every list response, full only on a single-record
`show`. This is a real, verified backend behavior — see Verified Contract Constraints §1.

Plan reference: `frontend-documentation/frontend-implementation-plan.md:910` ("CRUD, `/verify`,
`/unverify` — reference masked in lists, full on show; duplicate `(vendor,tenant)` → 422").
Source: `Modules/Vendor/App/Http/Controllers/Admin/VendorPayoutAccountController.php`,
`Modules/Vendor/App/Http/Requests/Admin/VendorPayoutAccount/`,
`Modules/Vendor/App/resources/Admin/VendorPayoutAccount/`,
`Modules/Vendor/App/Services/VendorPayoutAccountService.php`,
`Modules/Vendor/App/Filters/VendorPayoutAccountFilter.php`,
`Modules/Vendor/App/Models/VendorPayoutAccount.php`,
`Modules/Vendor/App/Exceptions/DuplicatePayoutAccountException.php`,
`Modules/Vendor/Database/migrations/2026_06_20_040800_create_vendor_payout_accounts_table.php`,
`app/Support/MasksSensitiveReference.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Vendor/routes/admin-api.php:62-70` · Middleware:
`VendorPayoutAccountController.php:36-41`

| Operation           | Method | Path                              | Permission middleware              | Frontend method    |
| -------------------- | ------ | ---------------------------------- | ----------------------------------- | ------------------- |
| List payout accounts | `GET`  | `/vendor-payout-accounts`          | `vendor-payout-accounts.show`       | `list(query)`        |
| Show payout account  | `GET`  | `/vendor-payout-accounts/{id}`     | `vendor-payout-accounts.show`       | `show(id)`           |
| Create payout account| `POST` | `/vendor-payout-accounts`          | `vendor-payout-accounts.create`     | `create(payload)`    |
| Update payout account| `PUT`  | `/vendor-payout-accounts/{id}`     | `vendor-payout-accounts.update`     | `update(id, payload)`|
| Delete payout account| `DELETE`| `/vendor-payout-accounts/{id}`    | `vendor-payout-accounts.destroy`    | `destroy(id)`        |
| Verify               | `POST` | `/vendor-payout-accounts/{id}/verify`   | **`vendor-payout-accounts.verify`** | `verify(id)`   |
| Unverify             | `POST` | `/vendor-payout-accounts/{id}/unverify` | **`vendor-payout-accounts.verify`** | `unverify(id)` |

- **There is no `vendor-payout-accounts.unverify` permission key.** Both `verify` and
  `unverify` are gated by the single `vendor-payout-accounts.verify` middleware entry
  (`VendorPayoutAccountController.php:41`, `->only(['verify', 'unverify'])`). Do not invent a
  separate unverify key — this mirrors Admins' `toggle-status`/`admins.update` pattern
  (single permission backing two/multiple actions) but here **both** actions genuinely share
  one key rather than one action borrowing another's key.
- Update is a plain `PUT` — there is no multipart variant; nothing in the payload is a file.
- `acl.php` (`Modules/Vendor/config/acl.php:107-132`) defines exactly five keys under
  `vendor-payout-accounts`: `show`, `create`, `update`, `destroy`, `verify`. No `export`/
  `import` keys exist for this resource — there is no export/import job workflow here, unlike
  Admins/TenantBranches.

## Screens

Sidebar group **Marketplace → Vendor Payout Accounts**; hidden unless
`vendor-payout-accounts.show` is granted. All routes lazy-loaded; guard failure redirects to
`/forbidden` and never ends the session (project-wide convention).

| Route                              | Screen      | Route permission                | Other guards          |
| ------------------------------------ | ----------- | -------------------------------- | ----------------------- |
| `/vendor-payout-accounts`            | List        | `vendor-payout-accounts.show`    | —                        |
| `/vendor-payout-accounts/new`        | Create form | `vendor-payout-accounts.create`  | `unsavedChangesGuard`    |
| `/vendor-payout-accounts/:id`        | Detail      | `vendor-payout-accounts.show`    | —                        |
| `/vendor-payout-accounts/:id/edit`   | Edit form   | `vendor-payout-accounts.update`  | `unsavedChangesGuard`    |

## Models

`VendorPayoutAccount` (detail — full `external_account_reference`),
`VendorPayoutAccountListItem` (list row — carries `external_account_reference_masked`
instead, a genuinely different field name, not the same key truncated),
`VendorPayoutAccountCreatePayload` / `VendorPayoutAccountUpdatePayload` (writes),
`VendorPayoutAccountListQuery` (filters). No export/import job models apply to this feature.

## Payload and Response Shapes

### Create payload (JSON only)

```jsonc
{
  "vendor_id": 12,
  "tenant_id": 3,
  "provider": "stripe",
  "external_account_reference": "acct_1N... (bank token / IBAN / wallet id)",
  "is_verified": 0            // optional; nullable in:0,1
}
```

### Update payload (JSON only, partial)

All fields are `sometimes` — only supplied keys are validated/persisted
(`UpdateVendorPayoutAccountRequest.php:29-41`). `vendor_id`/`tenant_id` **can** be sent on
update (unlike TenantBranches, where `tenant_id` is create-only) but changing them still runs
the composite-unique check against the *other* value (existing or newly supplied) — see
Constraint 3.

### List shape (masked) vs. detail shape (full) — side by side

`VendorPayoutAccountCollection::toArray()` (`VendorPayoutAccountCollection.php:16-38`) builds
list rows manually field-by-field (does **not** delegate to the resource class), and
`VendorPayoutAccountResource::toArray()` (`VendorPayoutAccountResource.php:15-42`) is used only
for `show`:

| Field                                | List row (`GET /vendor-payout-accounts`) | Detail (`GET /vendor-payout-accounts/{id}`) |
| -------------------------------------- | ------------------------------------------- | ---------------------------------------------- |
| `id`                                    | yes                                          | yes                                              |
| `vendor_id`                             | yes                                          | yes                                              |
| `tenant_id`                             | yes                                          | yes                                              |
| `provider`                              | yes                                          | yes                                              |
| `external_account_reference`            | **absent**                                   | **present, in full**                             |
| `external_account_reference_masked`     | **present** (`"****1234"` shape)             | **absent**                                       |
| `is_verified`                           | yes                                          | yes                                              |
| `created_at` / `updated_at`             | yes                                          | yes                                              |
| `vendor` (`{id, name, slug}`)           | **absent** — collection never eager-loads/embeds it | present, `whenLoaded('vendor')` (always loaded by `showWith()`) |
| `tenant` (`{id, name}`)                 | **absent**                                   | present, `whenLoaded('tenant')` (always loaded) |

```jsonc
// List row
{
  "id": 41,
  "vendor_id": 12,
  "tenant_id": 3,
  "provider": "stripe",
  "external_account_reference_masked": "****6789",
  "is_verified": false,
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z"
}
```

```jsonc
// Detail (show)
{
  "id": 41,
  "vendor_id": 12,
  "tenant_id": 3,
  "provider": "stripe",
  "external_account_reference": "acct_1N2X3Y4Z6789",
  "is_verified": false,
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z",
  "vendor": { "id": 12, "name": "Acme Traders", "slug": "acme-traders" },
  "tenant": { "id": 3, "name": "Downtown Mall" }
}
```

**The plan's masking claim is confirmed exactly as stated** — with one refinement worth
recording precisely: the masked field is not the same JSON key with a masked value, it is a
**different key** (`external_account_reference_masked` vs. `external_account_reference`).
Do not build a type that assumes one field name flips between masked/full — model them as two
distinct optional fields on a shared base, or as two separate response types.

### Mask format

`MasksSensitiveReference::mask()` (`app/Support/MasksSensitiveReference.php:19-30`): four
literal `*` characters followed by the **last 4 characters** of the raw reference
(`str_repeat('*', 4) . mb_substr($reference, -4)`), e.g. a reference ending in `6789` masks to
`****6789`. A `null`/empty reference, or one **at or under 4 characters**, collapses to the
literal string `****` (no trailing characters at all — do not assume the mask is always 8
characters).

## Validation Rules

Mirrors `StoreVendorPayoutAccountRequest` / `UpdateVendorPayoutAccountRequest`
(`Modules/Vendor/App/Http/Requests/Admin/VendorPayoutAccount/`).

| Field                          | Create                                             | Update                                             |
| -------------------------------- | ----------------------------------------------------- | ----------------------------------------------------- |
| `vendor_id`                      | required, `exists:vendors,id`, composite-unique with `tenant_id` | sometimes, `exists:vendors,id`, composite-unique with `tenant_id` (ignores current row) |
| `tenant_id`                      | required, `exists:tenants,id`                          | sometimes, `exists:tenants,id`                          |
| `provider`                       | required, string, max 100                              | sometimes, string, max 100                              |
| `external_account_reference`     | required, string, max 1000                              | sometimes, string, max 1000                              |
| `is_verified`                    | nullable, `in:0,1`                                      | sometimes, `in:0,1`                                     |

There is **no format validation** on `provider` (any string ≤100 chars) or on
`external_account_reference` (any string ≤1000 chars — no IBAN/SWIFT/routing-number pattern,
no provider-specific shape check). The frontend should not assume the backend will reject a
malformed bank reference; if format validation matters it must be client-side and is not
mirrored from any server rule (there isn't one to mirror).

## Verified Contract Constraints

1. **Masking is real and precisely as described.** `VendorPayoutAccountCollection` builds each
   row through `MasksSensitiveReference::mask($item->external_account_reference)` into
   `external_account_reference_masked` (`VendorPayoutAccountCollection.php:24`);
   `VendorPayoutAccountResource` (single-record `show`) returns the raw
   `external_account_reference` unmasked (`VendorPayoutAccountResource.php:22`). The two
   surfaces use genuinely different Resource/Collection classes with different field sets —
   this is not a conditional branch inside one shared class.
2. **The reference is encrypted at rest**, independent of the masking above. The model casts
   `external_account_reference` to Laravel's `encrypted` cast (`VendorPayoutAccount.php:33`,
   tagged `SEC-001` in a code comment) — decrypted transparently on read, so the frontend never
   sees ciphertext, but this is a second, separate layer of protection beyond list-masking.
3. **Duplicate `(vendor_id, tenant_id)` is a 422 on the happy path, and also under a race.**
   `StoreVendorPayoutAccountRequest` enforces a composite `Rule::unique('vendor_payout_accounts',
   'vendor_id')->where('tenant_id', ...)` (`StoreVendorPayoutAccountRequest.php:24-27`); the
   DB also has a hard `unique(['vendor_id', 'tenant_id'])` constraint
   (`create_vendor_payout_accounts_table.php:20`). `VendorPayoutAccountService::createOne()`/
   `updateOne()` additionally catch a `QueryException` with SQLSTATE `23000` and rethrow as
   `DuplicatePayoutAccountException`, which the controller maps to a clean `422` with the
   `vendor::app.admin.vendor_payout_accounts.duplicate-account` message
   (`VendorPayoutAccountController.php:106-107, 124-125`,
   `VendorPayoutAccountService.php:49-57, 110-118`) — this is a **message-only 422** (no
   `errors` object shaped like a per-field validation failure), distinct from the normal 422
   validation envelope. Do not assume every 422 on this endpoint has an `errors.vendor_id` key;
   the race-condition path does not.
4. **`vendor_id`/`tenant_id` are allowed on update, unlike TenantBranches' `tenant_id`.**
   `UpdateVendorPayoutAccountRequest` accepts both as `sometimes` fields
   (`UpdateVendorPayoutAccountRequest.php:30-37`) and, when `tenant_id` is omitted, resolves the
   effective tenant from the existing row purely to run the composite-unique check accurately
   (lines 22-27). An edit form **may** offer vendor/tenant pickers, unlike the equivalent
   TenantBranches screen.
5. **Changing the payout destination silently un-verifies the account (`BUG-001` in source
   comments) — this is undocumented in plan.md and is the single most important UX fact for
   this screen.** `VendorPayoutAccountService::updateOne()` calls `destinationChanged()`
   (comparing `provider`/`external_account_reference` against the stored values) and, if either
   changed **and the caller did not explicitly send `is_verified` in the same request**, forces
   `is_verified = false` before persisting (`VendorPayoutAccountService.php:93-100,
   363-372`). A verified account that has its provider or reference edited reverts to
   unverified with **no distinct signal in the response** (writes are message-only — see
   Constraint 7); the edit form must warn the operator before submitting a destination change on
   a verified account, and the detail/list screen must refetch after any update to show the
   possibly-reset verification state.
6. **Verify/unverify share one permission key and are idempotent bodyless POSTs** with no
   request payload (`verify(int $id)` / `unverify(int $id)`,
   `VendorPayoutAccountController.php:136-164`) that simply set `is_verified` to `true`/`false`
   (`VendorPayoutAccountService.php:344-355`) — calling `verify` on an already-verified account
   is a no-op 200, not an error, unlike Admins' non-idempotent `toggle-status`.
7. **Writes are message-only.** Create (`201`)/update (`200`)/delete (`200`)/verify/unverify
   (`200`) all return no `data` (`VendorPayoutAccountController.php:100-164`); an `undefined`
   result **is** success, and the id/verification state must be re-fetched to display, never
   inferred from the write response.
8. **`search` is an accepted-but-inert filter, same pattern as TenantBranches.** The controller
   forwards `search`, `vendorId`, `tenantId`, `provider`, `isVerified`
   (`VendorPayoutAccountController.php:61`), but `VendorPayoutAccountFilter` implements only
   `vendorId()`, `tenantId()`, `provider()`, `isVerified()`, and `dateRange()`
   (`VendorPayoutAccountFilter.php:11-38`) — **there is no `search()` method**, so
   `tucker-eric/eloquentfilter` silently drops the `search` query key with zero effect. Do not
   wire a free-text search box to this endpoint expecting it to filter anything; only
   `vendorId`, `tenantId`, `provider` (exact string match), and `isVerified` actually filter.
9. **`isVerified` is cast to a PHP boolean before the `where`**
   (`VendorPayoutAccountFilter.php:26-29`, `(bool) $value`) — send `1`/`0`/`true`/`false`, all
   coerce correctly through PHP's bool cast; this differs from Admins' `isActive`, which is a
   bare (uncast) `where()` requiring exactly `1`/`0`.
10. **No sort parameter is documented as unsupported by the controller, but the generic
    `BaseController` whitelist still applies.** `VendorPayoutAccountController` does not
    override `indexSortableColumns()`, so `sortBy`/`sortDirection` (or snake_case) are accepted
    against the default whitelist `id`, `created_at`, `updated_at`
    (`BaseController.php:77-80`); an unrecognized column silently falls back to the default sort
    rather than erroring. This mirrors TenantBranches' Constraint 2, not Admins' OPEN-1 — verify
    per-controller, do not assume "no sort."
11. **No `X-Tenant-ID` header and the admin guard is not tenant-scoped** — the controller
    comment states explicitly "the admin guard is global, so lookups are not scoped"
    (`VendorPayoutAccountController.php:19-21`). `tenant_id` in the create/update body is the
    documented plan.md §5 exception for platform-admin-created tenant-owned/vendor-scoped
    resources, not a tenant-isolation violation.
12. **No export/import workflow exists for this resource.** `acl.php` defines only `show`,
    `create`, `update`, `destroy`, `verify` (`Modules/Vendor/config/acl.php:107-132`) — there is
    no `.export`/`.import` key and no route for either in `admin-api.php:62-70`. Do not reuse
    the Admins/TenantBranches export-button/import-dialog machinery here; there is nothing to
    wire it to.
13. **Gating is UX only.** Every control should be behind `*appHasPermission` with the five
    `vendor-payout-accounts.*` keys; the server re-checks via the middleware entries
    (`VendorPayoutAccountController.php:36-41`).

## Error Handling

| Status | Where it occurs                                             | Rendering |
| ------ | ------------------------------------------------------------- | --------- |
| `422`  | create/update field validation (`errors` object present)      | Field-level mapping onto `vendor_id`, `tenant_id`, `provider`, `external_account_reference`, `is_verified` |
| `422`  | duplicate `(vendor_id, tenant_id)` — happy-path or race-condition (`DuplicatePayoutAccountException`, message-only, **no `errors` object**) | Inline summary / toast using the server message; do not attempt to map it onto a specific field |
| `404`  | unknown id on show/update/delete/verify/unverify (`handleNotFoundException`) | Not-found state or toast; never a logout |
| `500`  | any other exception on create/update/delete (`internalServerErrorResponse`) | Generic error toast |
| `403`  | permission denial on any of the five `vendor-payout-accounts.*` middleware entries | Standard forbidden handling — redirect on direct navigation, toast on in-page action; never signs out |

Never happens here: an optimistic verification-state flip before the write confirms and the
screen refetches (Constraint 5 makes this actively wrong to do), a delete/verify refusal body
beyond the generic not-found/500 (no domain-specific 400 branch exists in this controller,
unlike Admins' privilege refusals), or an export/import affordance (none exists).

## Screen States

| Screen             | States |
| --------------------- | ------ |
| Payout account list   | loading · error + retry · ready: table (vendor, tenant, provider, masked reference, verified chip, `created_at`, actions) · filtered-empty (`vendorId`/`tenantId`/`provider`/`isVerified` active → clear filters; `search` is inert, do not surface it as a working filter — Constraint 8) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: create only (no export/import — Constraint 12) |
| Payout account form   | loading (edit) · error + retry · not-found (bad id) · ready: vendor/tenant pickers (create required; update optional per Constraint 4), provider text field, reference field (masked display on load if pre-filled from a list navigation, full value only after an explicit `show` fetch), `is_verified` toggle, **destination-change warning** before submit on edit when the account is currently verified and provider/reference changed (Constraint 5) · inline summary + field errors · duplicate-pair 422 rendered as a summary banner, not a field error (Constraint 3) · unsaved-changes confirm |
| Payout account detail  | loading · error + retry · not-found · ready: identity header, **full unmasked reference** (only place it appears), verified/unverified badge, verify/unverify action (single shared permission, idempotent — Constraint 6), `created_at`/`updated_at` |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`vendorPayoutAccounts`, `filters`, `table`,
  `paginator`, `validation` trees).
- The masked reference (`****6789`) and the full reference are both effectively LTR tokens
  (alphanumeric provider ids/IBANs); wrap in `<bdi dir="ltr">` on both list and detail,
  consistent with the phone-number handling in admins.md/tenant-branches.md, to prevent the
  bidi algorithm from reordering characters in RTL layout.
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (stacked cards under 768 px), consistent with the rest of the CRUD blueprint.

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select` (vendor and tenant pickers — vendor from
`GET /vendors/list-dropdown`, tenant from `GET /tenants/list-dropdown`, both documented
elsewhere), `not-found-state` introduced by roles.md/admins.md. No async-job machinery is
needed (Constraint 12). No new shared component is introduced; the destination-change
verification warning (Constraint 5) is feature-local — no other current admin screen has an
equivalent "editing this field silently reverts a status flag" behavior worth generalizing yet.

## Verification

- No admin-guard feature test file for this controller was found under
  `Modules/Vendor/Tests/Feature/` at the paths searched; `VendorSubResourceCrudTest.php` and
  `VendorPortalDualScopingTest.php` exist but their coverage (vendor-portal/tenant dual-scoping
  surfaces, not the admin surface) was not exhaustively read for this doc. Treat the admin
  contract above as verified from source (controller, requests, resources, service, migration,
  exception, filter, model) but confirm end-to-end admin-guard test coverage with backend before
  relying on it for release sign-off.
- Frontend spec coverage should assert: path + verb per endpoint; list rows contain
  `external_account_reference_masked` and never `external_account_reference`; detail contains
  `external_account_reference` and never the masked field; the mask helper's exact format
  (`****` + last 4, or bare `****` for short/empty values) if the frontend re-derives it for
  optimistic UI (it should not — always trust the server value); duplicate-pair 422 rendered
  without field mapping; `is_verified` filter coerces `1`/`0`/`true`/`false`; `search` filter
  sent but asserted to have no effect (mirrors tenant-branches spec pattern); verify/unverify
  are idempotent bodyless POSTs behind one shared permission; a destination-change edit warns
  before submit when the account is currently verified.

## Known Limitations and Open Questions

- **BUG-001 (source-flagged) — silent re-unverification on destination change.** Documented in
  Constraint 5. The frontend must not treat a successful update-with-destination-change as
  preserving verification status; always refetch and surface the reset explicitly.
- **Duplicate-pair 422 has no `errors` object.** Unlike ordinary validation 422s, the
  `DuplicatePayoutAccountException` path returns a flat message with an empty `errors` array
  (`errorResponse([], $e->getMessage(), 422)` — `VendorPayoutAccountController.php:107, 125`).
  A generic 422 handler that always expects `errors.<field>` will render nothing for this case
  unless it falls back to the summary message.
- **No format validation on `provider` or `external_account_reference`.** Any string up to the
  length limit passes server-side; there is no provider enum, no IBAN/SWIFT pattern, no
  routing-number check. If the product wants format enforcement, it must be added client-side
  with no backend rule to mirror or fall back on.
- **No export/import for this resource**, unlike Admins/TenantBranches — confirmed absent
  (Constraint 12), not merely out of scope for this doc.
- **No admin-guard feature test located for this controller at the time of writing** — flag to
  backend if end-to-end coverage is required before building this screen for production.
