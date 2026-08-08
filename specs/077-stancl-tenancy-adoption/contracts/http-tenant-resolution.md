# Contract: HTTP tenant resolution

**Feature**: 077-stancl-tenancy-adoption · Satisfies REQ-077-009, -013, -015, -016, and Group E

Externally observable behavior of every HTTP surface. This is the contract that must **not** change for correctly-scoped requests.

---

## 1. Middleware execution order

Non-negotiable, enforced by an explicit `priority()` array in `bootstrap/app.php` — never by route-array order.

```
1. SetApiLanguage, SetTimezone            (api group, prepended)
2. auth:{guard}                            (omitted only on genuinely public storefront routes)
3. Membership / workspace resolution       (ResolveVendorTenantMiddleware; claim reconciliation)
4. InitializeCurrentTenant                 ◄── inserted here
5. SubstituteBindings + tenant-keyed rate limiting
6. permission: / tenantPermission: / vendorPermission:
7. Form Request validation, controller action
8. EndTenancyAfterResponse                 (terminable, unconditional)
```

**Why 4 sits between 3 and 5**: route-model binding must observe the scope, so cross-tenant binding 404s naturally (REQ-077-016). Placing it before 3 would initialize context for an unverified actor; after 5 would let bindings load cross-tenant rows.

**Implementation notes**

- Delete the generated `makeTenancyMiddlewareHighestPriority()`. It prepends identification middleware above `Authenticate`, inverting steps 2–4.
- Copy the framework default priority array from the locked v12.58.0 `Kernel::$middlewarePriority` and insert `InitializeCurrentTenant`. A partial list silently drops unlisted classes from the sort.
- Ship the priority array as an isolated commit with the feature flag off, so any ordering regression is attributable (REQ-077-018).

---

## 2. Per-surface resolution

| Surface | Tenant from | Membership check | Initializes? |
|---|---|---|---|
| `admin-api` | — | `permission:*` | **No.** Cross-tenant is normal; context only via explicit act-as |
| `tenant-api` | authenticated tenant admin's own `tenant_id` | active claim + status policy | Yes |
| `vendor-api` | `X-Tenant-ID` header | approved `tenant_vendors` row for `(vendor_id, tenant_id)` | Yes, after workspace middleware |
| `user-api` | authenticated customer's `tenant_id` | if header present it must equal the claim, else 404 | Yes |
| Storefront (public) | unified resolver: validated `X-Tenant-ID`, else host → `tenants.code` | tenant exists + active | Yes |

The storefront resolver replaces the duplicated `Cms\StorefrontTenantResolver` and `Seo\SeoTenantResolver` with one implementation (research F-02 sibling concern).

---

## 3. `X-Tenant-ID` contract

1. `X-Tenant-ID` is the **only** accepted explicit selector. Header names remain case-insensitive in transport.
2. Value must be a single positive base-10 integer. Reject arrays, signs, decimals, whitespace padding, and repeated conflicting headers.
3. The header is a **candidate identifier, never authorization**. Membership is always verified after resolution.
4. `tenant_id` in the request body or query string is **never** authority (REQ-077-009). Platform-admin filter parameters are a separate, explicitly-authorized input on `admin-api` only.
5. If the package's `InitializeTenancyByRequestData` is ever mounted, set `::$header = 'X-Tenant-ID'` and `::$queryParameter = null` **on the concrete class** — the abstract base redeclares `$onFail`/statics, so base-class assignment is silently ignored. Preferred posture: never mount it, and assert its absence from the route list.

---

## 4. Uniform failure envelope

Every resolution failure returns byte-identical output (REQ-077-016):

```json
{
  "data": null,
  "success": false,
  "statusCode": 404,
  "message": "<standard not-found message>"
}
```

Indistinguishable causes:

| Cause |
|---|
| Header absent on a surface that requires it |
| Header malformed |
| Tenant id does not exist |
| Tenant exists but is suspended (non-allowlisted route) |
| Tenant exists, actor is not a member |
| Vendor–tenant relationship pending / suspended / rejected / absent |
| Customer's claim does not match the supplied header |

**404, never 403** — anti-enumeration, per constitution Principle I.

**Test**: response bodies and headers compared byte-for-byte across all seven causes; timing differences are not in scope but must not be introduced deliberately.

### Suspended-tenant exception

On `tenant-api` allowlisted routes only, a suspended tenant receives a normal response that unambiguously conveys suspension and the reactivation path (REQ-077-015b). This is the single deliberate deviation from indistinguishability, and it applies only *after* successful authentication as a member of that tenant — so it discloses nothing to a non-member.

---

## 5. Vendor dual-scope route coverage

Group E must mount workspace middleware on every vendor route group serving tenant-owned data, and explicitly annotate those that intentionally do not.

| Module | Current | Required |
|---|---|---|
| Category | **missing** | Mount — `categories` is tenant-owned |
| Tax | **missing** | Mount — `taxes` is tenant-owned |
| Reports | **missing** | Mount — reads `commerce_report_snapshots`; cross-tenant aggregate risk |
| Notification | **missing** | Classify, then mount or annotate |
| Area | missing | **Annotate as intentional** — global reference data |
| Currency | missing | **Annotate as intentional** — global reference data |
| Auth | missing | **Annotate as intentional** — workspace cannot precede authentication |
| Brand, Commission, Core, Dashboard, Faqs, Inventory, Order, OrderReturn, Pricing, Product, Refund, Review, Settings, SettlementPayout, Shipping, ShippingProvider, Vendor, VendorAdmin | mounted | No change |

Annotation is a comment plus a test asserting the module is on a named "intentionally unscoped vendor surface" list, so a future audit does not re-flag it and an accidental omission is not mistaken for a deliberate one.

---

## 6. Unchanged contracts

- URL prefixes stay `api/{admin,tenant,user,vendor}/v1/...`; no `/{tenant}` path segment.
- Route names stay `<surface>-api.<entity>.<action>`.
- The `{data, success, statusCode, message}` envelope is unchanged.
- Form Request `failedValidation()` still returns `{errors, message, statusCode: 422}`.
- Published Postman collections remain valid without regeneration.
