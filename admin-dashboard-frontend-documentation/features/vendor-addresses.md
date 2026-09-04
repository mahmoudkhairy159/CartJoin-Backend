# Vendor Addresses — Marketplace

## Implementation status

Implemented as a **vendor-scoped tab on the Vendor detail page**
(`src/app/features/vendor-addresses/`), not as a top-level route: an address is a wholly-owned
child of the vendor the operator is already viewing.

Create and edit both run in `VendorAddressDialogComponent`, a modal in Tagus's
`.create-dialog-box` chrome. `vendor_id` is fixed by the tab and re-sent on **both** verbs —
`UpdateVendorAddressRequest` marks it `required`, not `sometimes`. `tenant_id` is never sent from
this surface; the tab manages the vendor's own addresses, and tying one to a tenant belongs to the
tenant-scoped surface. Every other field is `nullable`, so the form has no required control at all
— only the length caps the rules declare (`line1`/`line2` 500, `postal_code`/`phone` 50). Blank
text is sent as `null` rather than `""`; the three geography ids are always sent, `null` included,
because that is how a level gets cleared.

**Permissions are `vendors.*`, not `vendor-addresses.*`.** `VendorAddressController` gates on
`vendors.show` / `vendors.create` / `vendors.update` / `vendors.destroy`, and no
`vendor-addresses.*` key exists in `config/acl.php` or the generated `PermissionKey` union.
`VENDOR_ADDRESS_PERMISSIONS` aliases the vendor keys so no screen hand-writes one.

## Scope

Platform-admin CRUD over a vendor's physical addresses (legal, warehouse, office, returns) for
the `admin-api` guard. A vendor address is global by default and only optionally tied to one
tenant (`tenant_id` nullable) — modeling a vendor address that applies platform-wide (e.g. a
single legal HQ) as well as a tenant-scoped one (e.g. a returns address specific to one
storefront). Five endpoints, no status action, no export/import, no verify step — the smallest
of the three Vendor sub-resource features (compare Vendor Documents' 7 + approve/reject and
Vendor Payout Accounts' 7 + verify/unverify).

Plan reference: `frontend-documentation/frontend-implementation-plan.md:911` ("CRUD" only, 5
endpoints — confirmed exactly 5 below, no additional action routes exist).
Source: `Modules/Vendor/App/Http/Controllers/Admin/VendorAddressController.php`,
`Modules/Vendor/App/Http/Requests/Admin/VendorAddress/`,
`Modules/Vendor/App/resources/Admin/VendorAddress/`,
`Modules/Vendor/App/Filters/VendorAddressFilter.php`,
`Modules/Vendor/App/Models/VendorAddress.php`,
`Modules/Vendor/App/Enums/VendorAddressType.php`,
`Modules/Vendor/Database/migrations/2026_06_20_303000_create_vendor_addresses_table.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Vendor/routes/admin-api.php:42-48` · Middleware:
`VendorAddressController.php:36-39`

| Operation           | Method   | Path                       | Permission middleware | Frontend method       |
| --------------------- | -------- | ---------------------------- | ----------------------- | ----------------------- |
| List vendor addresses | `GET`    | `/vendor-addresses`           | `vendors.show`          | `list(query)`            |
| Show vendor address   | `GET`    | `/vendor-addresses/{id}`      | `vendors.show`          | `show(id)`               |
| Create vendor address | `POST`   | `/vendor-addresses`           | `vendors.create`        | `create(payload)`        |
| Update vendor address | `PUT`    | `/vendor-addresses/{id}`      | `vendors.update`        | `update(id, payload)`    |
| Delete vendor address | `DELETE` | `/vendor-addresses/{id}`      | `vendors.destroy`       | `destroy(id)`             |

- **There is no `vendor-addresses.*` permission key set at all — a real, undocumented
  deviation from every other sub-resource in this codebase (TenantBranches, VendorPayoutAccounts,
  VendorDocuments each have their own dedicated ACL block).** `VendorAddressController` gates
  every action on the **`vendors.*`** keys instead: `vendors.show` (index/show),
  `vendors.create` (store), `vendors.update` (update), `vendors.destroy` (destroy)
  (`VendorAddressController.php:36-39`). Confirmed by reading `Modules/Vendor/config/acl.php`
  directly: it defines a `vendors` ACL block with `show`/`create`/`update`/`destroy`
  (lines 15-28) and no `vendor-addresses` block anywhere in the file. **Do not invent a
  `vendor-addresses.show`/`.create`/`.update`/`.destroy` key set — gate every control in this
  feature on the corresponding `vendors.*` key**, and be aware that an operator who can manage
  vendor addresses can do so purely because they hold generic vendor-management permission, not
  a scoped one — there is no way to grant "manage vendor addresses" without also granting the
  broader `vendors.*` capability.
- The route group is named `vendor-addresses.` (`admin-api.php:42`,
  `->name('vendor-addresses.')`) — route *names* use the `vendor-addresses` prefix even though
  the *permission keys* enforced do not. Do not assume the route name implies a matching ACL
  namespace.
- Update is a plain `PUT`, no multipart variant — nothing in the payload is a file.

## Screens

Sidebar group **Marketplace → Vendor Addresses**; hidden unless `vendors.show` is granted (see
permission-key deviation above — the sidebar gate is on the vendor key, not a dedicated one).
All routes lazy-loaded; guard failure redirects to `/forbidden` and never ends the session.

| Route                       | Screen      | Route permission | Other guards          |
| ----------------------------- | ----------- | ------------------- | ----------------------- |
| `/vendor-addresses`            | List        | `vendors.show`       | —                        |
| `/vendor-addresses/new`        | Create form | `vendors.create`     | `unsavedChangesGuard`    |
| `/vendor-addresses/:id`        | Detail      | `vendors.show`       | —                        |
| `/vendor-addresses/:id/edit`   | Edit form   | `vendors.update`     | `unsavedChangesGuard`    |

## Models

`VendorAddress` (detail/list — identical shape, see Constraint 2), `VendorAddressCreatePayload`
/ `VendorAddressUpdatePayload` (writes, identical rule sets — see Validation Rules),
`VendorAddressListQuery` (filters). `VendorAddressType` reads as the generated int enum
(`1`=LEGAL, `2`=WAREHOUSE, `3`=OFFICE, `4`=RETURNS, `Modules/Vendor/App/Enums/
VendorAddressType.php:13-16`) — the model casts the DB column to this enum
(`VendorAddress.php:36`), but PHP backed enums serialize to their scalar int over JSON, so the
frontend still receives a plain integer in `type`, not an object.

## Payload and Response Shapes

### Create / Update payload (JSON only — identical rule set for both)

```jsonc
{
  "vendor_id": 12,               // required
  "tenant_id": 3,                // optional — nullable, ties the address to one tenant
  "type": 3,                     // optional — 1=LEGAL, 2=WAREHOUSE, 3=OFFICE, 4=RETURNS
  "country_id": 65,               // optional — NOT foreign-key validated, see Constraint 3
  "state_id": 210,                 // optional — NOT foreign-key validated
  "city_id": 1840,                  // optional — NOT foreign-key validated
  "line1": "12 Warehouse Rd",         // optional — free text, max 500
  "line2": "Unit 4",                   // optional — free text, max 500
  "postal_code": "11511",               // optional — free text, max 50
  "phone": "+201234567890"               // optional — free text, max 50, NO pattern check
}
```

`StoreVendorAddressRequest::rules()` and `UpdateVendorAddressRequest::rules()`
(`Modules/Vendor/App/Http/Requests/Admin/VendorAddress/{Store,Update}VendorAddressRequest.php`)
are **byte-for-byte identical** — both require only `vendor_id`; every other field (including
`type` and all address lines) is `nullable`/optional on both create and update. There is no
"required subset" the way TenantBranches requires `address.address`/`.latitude`/`.longitude`.

### List and detail response — identical shape

`VendorAddressResource` (`VendorAddressResource.php:11-38`) is used for both the single-item
`show` response and, via `VendorAddressResource::collection()`, every row in
`VendorAddressCollection` (`VendorAddressCollection.php:14`) — unlike Vendor Payout Accounts,
there is **no masking and no reduced list shape** here. Every field below appears identically
on both list and detail:

```jsonc
{
  "id": 7,
  "vendor_id": 12,
  "tenant_id": 3,
  "type": 3,
  "country_id": 65,
  "state_id": 210,
  "city_id": 1840,
  "line1": "12 Warehouse Rd",
  "line2": "Unit 4",
  "postal_code": "11511",
  "phone": "+201234567890",
  "created_at": "2026-08-01T10:00:00.000000Z",
  "updated_at": "2026-08-01T10:00:00.000000Z",
  "vendor": { "id": 12, "name": "Acme Traders", "slug": "acme-traders" }
}
```

`vendor` is `whenLoaded('vendor')` and always present on both admin index/show, since
`indexWith()`/`showWith()` both eager-load `['vendor.translations']`
(`VendorAddressController.php:62-71`).

### List query

Query: `page`, `per_page` (default 10) plus exactly the five filters the controller forwards
(`indexFilters`, `VendorAddressController.php:59`): `search`, `vendorId`, `tenantId`, `type`,
`countryId`. **All five actually filter** — see Constraint 4, the opposite finding from both
TenantBranches and Vendor Payout Accounts, where `search` (or several other forwarded keys) is
silently inert.

## Validation Rules

Mirrors `StoreVendorAddressRequest` / `UpdateVendorAddressRequest` — identical for create and
update.

| Field           | Create / Update                                     | Notes |
| ----------------- | ------------------------------------------------------ | ----- |
| `vendor_id`        | required, `exists:vendors,id`                            | the only required field |
| `tenant_id`         | nullable, `exists:tenants,id`                              | validated when present, never required |
| `type`               | nullable, integer, `Rule::in(VendorAddressType::getValues())` | rejects an out-of-range int with a 422 — a real difference from TenantBranches' unvalidated `address.type` |
| `country_id`          | nullable, integer                                            | **no `exists:` rule** — see Constraint 3 |
| `state_id`             | nullable, integer                                             | **no `exists:` rule** |
| `city_id`               | nullable, integer                                              | **no `exists:` rule** |
| `line1`                  | nullable, string, max 500                                        | free text |
| `line2`                   | nullable, string, max 500                                         | free text |
| `postal_code`               | nullable, string, max 50                                            | free text, no format/country-aware check |
| `phone`                       | nullable, string, max 50                                              | **no E.164 pattern**, unlike Admins'/TenantBranches' phone rule |

## Verified Contract Constraints

1. **Every control must be gated on `vendors.*` keys, not a dedicated `vendor-addresses.*`
   set — confirmed absent from `acl.php`.** See the Endpoints section for the full explanation;
   this is the single most important fact for this feature and the clearest deviation from
   plan.md, which does not call it out.
2. **List and detail are the same shape**, exactly like TenantBranches (compare
   `TenantBranchResource`/`BaseTenantBranchResource` being identical) and unlike Vendor Payout
   Accounts (masked list vs. full detail). Do not special-case the list row as a reduced type;
   both surfaces use the same `VendorAddressResource` class.
3. **`country_id`/`state_id`/`city_id` are unvalidated foreign references — confirmed the same
   gap TenantBranches documents for its address sub-fields.** Neither `Store` nor
   `UpdateVendorAddressRequest` declares an `exists:` rule for any of the three
   (`{Store,Update}VendorAddressRequest.php`, both files, lines 19-21); the migration declares
   them as plain `unsignedBigInteger` columns with an explicit code comment "Soft cross-module
   references to Area tables — no FK" (`create_vendor_addresses_table.php:24-27`). Sending an
   arbitrary/non-existent id for any of the three reaches the database with no 422. The frontend
   must client-validate these against the Area module's live country/state/city lists itself,
   exactly as tenant-branches.md recommends for its equivalent fields — this is the same known
   gap recurring in a second module, not a new one.
4. **All five forwarded filters actually work — a positive difference from TenantBranches and
   Vendor Payout Accounts.** `VendorAddressFilter` implements `search()` (LIKE across `line1`,
   `line2`, `postal_code`, `phone`), `vendorId()`, `tenantId()`, `type()`, and `countryId()`
   (`VendorAddressFilter.php:11-39`) — every key the controller forwards
   (`VendorAddressController.php:59`) has a matching filter method. Build the filter bar
   expecting all five to be live; do not assume `search` is inert here just because it is inert
   on the module's sibling resources.
5. **`type` omitted on create leaves the DB default (`OFFICE` = 3), not `null` — the same
   silent-default pattern TenantBranches documents for `BranchAddressType`.** The migration
   declares `$table->unsignedTinyInteger('type')->default(3)`
   (`create_vendor_addresses_table.php:22`) and both FormRequests treat `type` as `nullable`
   with no default-injection logic of their own, so an omitted `type` on create relies entirely
   on the DB default. If the create form omits a type selector, every address silently becomes
   an OFFICE address, not an untyped one.
6. **`type` IS validated against the enum, unlike TenantBranches' equivalent field.** Both
   FormRequests apply `Rule::in(VendorAddressType::getValues())`
   (`{Store,Update}VendorAddressRequest.php:18`) — an out-of-range int (e.g. `99`) is rejected
   with a normal 422, a real improvement over TenantBranches' completely unvalidated
   `address.type`. Do not lump this field in with Constraint 3's "no validation" finding; only
   the three FK-like id fields lack validation, not `type`.
7. **`phone` has no format validation here**, unlike Admins' and TenantBranches' phone fields
   (both `^\+\d{10,15}$`). `phone` on `VendorAddress` is a bare `nullable|string|max:50` rule
   (`{Store,Update}VendorAddressRequest.php:25`) — any string up to 50 characters passes. If the
   product wants E.164 enforcement here it must be added client-side with nothing to mirror.
8. **Writes are message-only, standard `BaseController` behavior — no custom exception
   handling exists for this controller** (unlike Vendor Payout Accounts' duplicate-pair
   exception). `store`/`update`/`destroy` all delegate straight to `handleStore`/`handleUpdate`/
   `handleDestroy` (`VendorAddressController.php:98-116`) with no try/catch of their own; create
   (`201`)/update (`200`)/delete (`200`) return no `data` — an `undefined` result **is** success.
9. **No sort parameter is overridden; the generic `BaseController` whitelist applies** (`id`,
   `created_at`, `updated_at` — `BaseController.php:77-80`), since `VendorAddressController`
   does not override `indexSortableColumns()`. Same pattern as TenantBranches/Vendor Payout
   Accounts — verify per-controller, do not assume "no sort" the way admins.md's OPEN-1 does.
10. **No `X-Tenant-ID` header; `tenant_id` is a legitimate, always-optional request-body
    field.** The admin guard is global — there is no tenant scoping on this controller at all
    (no tenant-derived filtering, no `X-Tenant-ID` requirement). `tenant_id` being nullable
    (rather than required, as it is on TenantBranches' create) reflects that most vendor
    addresses are platform-wide by design, not a tenant-isolation exception needing special
    handling.
11. **No status field, no verify/approve step, no export/import** — confirmed absent: `acl.php`
    has no such keys under `vendors`/`vendor-addresses`, `admin-api.php:42-48` declares only the
    five CRUD routes, and the model has no boolean/status column
    (`VendorAddress.php:22-33`). This is the plainest CRUD surface of the three Vendor
    sub-resource features documented so far.
12. **Gating is UX only.** Every control should be behind `*appHasPermission`, but keyed on
    `vendors.show`/`.create`/`.update`/`.destroy` per Constraint 1 — the server re-checks via
    the same four middleware entries (`VendorAddressController.php:36-39`).

## Error Handling

| Status | Where it occurs                                    | Rendering |
| ------ | ----------------------------------------------------- | --------- |
| `422`  | create/update validation                                | Field-level mapping onto `vendor_id`, `tenant_id`, `type`, `country_id`/`state_id`/`city_id` (only when a non-integer is sent — no `exists` check backs these three, Constraint 3), `line1`, `line2`, `postal_code`, `phone` |
| `404`  | unknown id on show/update/delete (`handleNotFoundException`) | Not-found state or toast; never a logout |
| `500`  | any other exception on create/update/delete (`internalServerErrorResponse`) | Generic error toast |
| `403`  | permission denial on any of the four `vendors.*` middleware entries | Standard forbidden handling — redirect on direct navigation, toast on in-page action; never signs out |

Never happens here: a domain-specific 400 refusal (no such branch exists in this controller —
delete failures fall through to the generic 500/404 handling), a masked field anywhere in the
response (this resource has no sensitive-reference masking, unlike its sibling Payout Accounts
feature), or an export/import affordance.

## Screen States

| Screen               | States |
| ----------------------- | ------ |
| Vendor address list      | loading · error + retry · ready: table (vendor, tenant if set, type label, line1/line2 summary, city/state/country ids — display raw ids or resolve via the Area module's lookups, phone, `created_at`, actions) · filtered-empty (any of the five live filters active → clear filters — all five genuinely work, Constraint 4) · plain empty (→ create when permitted) · out-of-range page recovery · toolbar: create only, no export/import |
| Vendor address form      | loading (edit) · error + retry · not-found (bad id) · ready: vendor picker (required), tenant picker (optional, nullable), type select (validated server-side against the enum, defaults to OFFICE when left unset on create — Constraints 5-6), country/state/city selects (client-validate against the Area module's live lists — nothing catches a bad id server-side, Constraint 3), line1/line2/postal/phone free text (phone has no format check to mirror, Constraint 7) · inline summary + field errors · unsaved-changes confirm |
| Vendor address detail     | loading · error + retry · not-found · ready: identity header, vendor summary, type badge, full address block, phone, `created_at`/`updated_at` — no audit actors (`created_by`/`updated_by`) rendered, since neither `indexWith()` nor `showWith()` loads them (`VendorAddressController.php:62-71` loads only `vendor.translations`) |

## i18n and RTL

- All strings from `public/i18n/{en,ar}.json` (`vendorAddresses`, `filters`, `table`,
  `paginator`, `validation` trees).
- `type` renders via a label lookup (`VendorAddressType::label()` values are English-only in
  source — `LEGAL`/`Warehouse`/`Office`/`Returns`, `VendorAddressType.php:66-71` — the frontend
  must supply its own Arabic labels since the backend enum's `label()` method is not
  locale-aware and should not be surfaced to the UI directly).
- `phone` is strictly LTR; wrap in `<bdi dir="ltr">` on both list and detail, consistent with
  Admins/TenantBranches.
- `line1`/`line2` are free text and may be entered in Arabic; no special bidi handling beyond
  the field's own `dir` (inherits UI direction), same as TenantBranches' `address.address`.
- Layout uses logical CSS properties throughout; verified in light/dark, LTR/RTL, and at narrow
  widths (stacked cards under 768 px), consistent with the rest of the CRUD blueprint.

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `entity-select` (vendor picker from
`GET /vendors/list-dropdown`, tenant picker from `GET /tenants/list-dropdown`, both documented
elsewhere), `not-found-state` introduced by roles.md/admins.md. No async-job machinery applies
(Constraint 11). No new shared component is introduced; the country/state/city selects should
reuse whatever Area-module picker component the product already has for other address-bearing
forms (e.g. TenantBranches' address sub-form) rather than being built fresh here, since both
features share the identical "unvalidated soft FK id" shape.

## Verification

No admin-guard feature test file specific to `VendorAddressController` was found under
`Modules/Vendor/Tests/Feature/` at the paths searched during this audit; treat the contract
above as verified from source (controller, both FormRequests, both resource classes, filter,
model, migration, enum) but not from an executed test. Flag this gap to backend if end-to-end
admin-guard coverage is required before building this screen.

Frontend spec coverage should assert: path + verb per endpoint; every control gated on
`vendors.*` keys and never a `vendor-addresses.*` key (Constraint 1); list and detail resources
have the identical field set (Constraint 2); all five filters (`search`, `vendorId`,
`tenantId`, `type`, `countryId`) sent and each independently affects results, unlike the
sibling modules' inert filters (Constraint 4); `type` client-validated against
`VendorAddressType` values before submit and a 422 mapped onto `type` if an out-of-range value
somehow reaches the server (Constraint 6); `country_id`/`state_id`/`city_id` client-validated
against live Area-module lists since nothing server-side catches a bad id (Constraint 3);
message-only writes treated as success; 404/403/500 handling per the Error Handling table.

## Known Limitations and Open Questions

- **No dedicated `vendor-addresses.*` ACL namespace exists (Constraint 1).** This is the
  clearest doc-drift found in this audit — plan.md lists Vendor Addresses as a peer feature to
  Vendor Payout Accounts and Vendor Documents (both of which do have dedicated ACL blocks) with
  no indication that this one instead piggybacks on the generic `vendors.*` permission set. If a
  future spec wants scoped "manage addresses only" access without granting full vendor
  management, that requires a backend ACL change, not a frontend workaround.
- **`country_id`/`state_id`/`city_id` are unvalidated soft references (Constraint 3)** — the
  same gap tenant-branches.md documents for its equivalent address sub-fields, now confirmed
  present in a second module. Recommend the frontend enforce these against the Area module's
  live lists client-side, since a malformed id reaches the database silently.
- **`phone` has no format rule (Constraint 7)**, a real inconsistency against Admins'/
  TenantBranches' `^\+\d{10,15}$` pattern on the field of the same name. If format consistency
  matters, flag to backend rather than papering over it with a client rule that then rejects
  values the server would happily accept.
- **`type` omitted on create silently becomes OFFICE (Constraint 5)**, mirroring TenantBranches'
  `BranchAddressType::STORE` default-on-omission behavior. Do not build a "no type selected"
  state for the create form — there is no way to persist an untyped address through this
  endpoint.
- **No admin-guard feature test located for this controller at the time of writing** — flag to
  backend if end-to-end coverage is required before production use.
