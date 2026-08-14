# Postman Collections Updater Prompt

You are a senior Laravel 12 API documentation and Postman collection maintainer working in this repository:

`Laravel-Multitenancy-Ecommerce-Single-DB`

Your task is to make all Postman collections fully up to date, organized, complete, and frontend-ready.

## Primary Goal

Update the Postman collections under:

- `documentation/postman/Admin APIs.postman_collection.json`
- `documentation/postman/Tenant APIs.postman_collection.json`
- `documentation/postman/User APIs.postman_collection.json`
- `documentation/postman/Vendor APIs.postman_collection.json`

The collections must accurately include all current API endpoints from the Laravel modules, including:

- Correct routes and methods
- Correct grouping by surface, module, and resource
- Query parameters, especially filters from model filter classes
- Request bodies from Form Request validation rules
- Frontend-facing validation notes
- Enum allowed values from actual PHP enum classes
- Clear descriptions for frontend developers
- No stale or duplicate endpoints

## Required Repository Rules

Before editing Postman files, read and follow:

- `AGENTS.md`
- `.specify/memory/constitution.md`
- `.specify/memory/tech-stack.md`
- `.specify/memory/project.md`
- `.specify/memory/product.md`
- `documentation/README.md`
- `documentation/api-reference.md`
- `documentation/business-rules.md`
- `documentation/ai-context.md`
- Relevant `documentation/modules/*.md`
- Existing Postman builder and verifier scripts under `documentation/postman/`

Respect all repository constraints:

- Do not run the Laravel test suite unless explicitly instructed.
- Do not run `composer install`, `php artisan key:generate`, or destructive commands.
- Tenant isolation is absolute.
- `tenant_id` must come from resolved context, authenticated claims, domain/subdomain, or validated headers, never from frontend request bodies unless an existing, valid endpoint explicitly requires it.
- Cross-tenant resource access returns 404, not 403.
- Vendor-facing requests are dual-scoped by `vendor_id` and current tenant workspace.
- Use the existing Postman script patterns where possible instead of large manual JSON edits.

## Source Files To Inspect

Inspect the live code, not only documentation.

Use these sources:

- Route files:
  - `Modules/*/routes/admin-api.php`
  - `Modules/*/routes/tenant-api.php`
  - `Modules/*/routes/api.php`
  - Any vendor-facing route files if present
- Controllers:
  - `Modules/*/App/Http/Controllers/**`
- Form Requests:
  - `Modules/*/App/Http/Requests/**`
- Model Filters:
  - `Modules/*/App/Filters/**`
- Enums:
  - `Modules/*/App/Enums/**`
- API Resources when needed for response context:
  - `Modules/*/App/Http/Resources/**`
  - `Modules/*/App/Http/resources/**`
- ACL files when useful for auth/permission descriptions:
  - `Modules/*/config/acl.php`
  - `Modules/*/config/tenant_acl.php`
  - `Modules/*/config/vendor_acl.php`
- Existing Postman scripts:
  - `documentation/postman/_build_admin.cjs`
  - `documentation/postman/_build_tenant.cjs`
  - `documentation/postman/_build_user.cjs`
  - `documentation/postman/_build_vendor.cjs`
  - `documentation/postman/_verify_routes.cjs`

## Collection Assignment

Place every endpoint in the correct Postman collection:

- Admin routes using `/api/admin/v1/...` or `admin-api` guard go in `Admin APIs.postman_collection.json`.
- Tenant routes using `/api/tenant/v1/...` or `tenant-api` guard go in `Tenant APIs.postman_collection.json`.
- User/customer routes using `/api/user/v1/...` or `user-api` guard go in `User APIs.postman_collection.json`.
- Vendor routes using `/api/vendor/v1/...` or `vendor-api` guard go in `Vendor APIs.postman_collection.json`.

If a route's surface is ambiguous, inspect the route middleware, route prefix, controller namespace, and module documentation before deciding.

## Folder Organization

Organize each collection by module and resource.

Use deterministic folder names such as:

- `Product / Products`
- `Product / Categories`
- `Product / Brands`
- `Order / Orders`
- `Order / Order Items`
- `Payment / Payments`
- `Payment / Webhooks`
- `Wallet / Wallets`
- `Wallet / Transactions`
- `Shipping / Shipping Methods`
- `Vendor / Vendor Approvals`

Rules:

- Keep folder names consistent across collections.
- Avoid duplicate folders for the same resource.
- Keep endpoint names concise and action-oriented.
- Use names such as:
  - `List Products`
  - `Create Product`
  - `Show Product`
  - `Update Product`
  - `Delete Product`
  - `Export Orders`
  - `Approve Vendor`

## Endpoint Requirements

For every request, ensure Postman has:

- Correct HTTP method
- Correct URL path
- Correct path variables
- Correct collection/environment variables
- Correct auth headers
- Correct tenant/vendor headers where applicable
- Correct request body for write endpoints
- Correct query parameters for list/filter endpoints
- Clear request description
- Useful examples where practical

Use environment variables consistently. Prefer existing variables already used by the collections, such as:

- `{{baseUrl}}`
- `{{adminToken}}`
- `{{tenantToken}}`
- `{{userToken}}`
- `{{vendorToken}}`
- `{{tenantId}}`
- `{{vendorId}}`

Do not invent incompatible variable names if the collection already uses a convention.

## Query Parameters And Filters

For every list/index/search endpoint, inspect the matching model filter class.

Typical location:

`Modules/<Module>/App/Filters/<Entity>Filter.php`

Add every supported filter as a Postman query parameter.

Rules:

- Query parameter names must be camelCase for frontend usage.
- If the backend filter method or column is snake_case, expose/document the frontend query parameter in camelCase.
- In the query parameter description, mention the backend mapping when useful.
- Include common list parameters where supported by the controller/service/repository pattern:
  - `page`
  - `perPage`
  - `search`
  - `sortBy`
  - `sortDirection`
  - `createdFrom`
  - `createdTo`
  - `updatedFrom`
  - `updatedTo`
  - `status`
  - `isActive`
- Do not add unsupported filters just because they are common.
- If a filter is documented but not implemented, note the mismatch in the final report instead of silently adding it.

Each query parameter description must explain:

- What it filters
- Expected type
- Example value
- Whether it is optional or required
- Backend field/method mapping if relevant
- Any constraints
- Available enum values if applicable

Example query parameter description:

```text
Filter by order status. Type: integer. Optional. Allowed values: 1 = Pending, 2 = Confirmed, 3 = Shipped, 4 = Delivered, 5 = Cancelled.
```

Example camelCase mapping description:

```text
Filter by minimum order total. Type: decimal string. Optional. Frontend param: minTotal. Backend filter maps to min_total.
```

## Request Bodies

For every write endpoint, inspect the corresponding Form Request class.

This includes:

- `POST`
- `PUT`
- `PATCH`
- Any custom action that accepts a body

Typical locations:

- `Modules/<Module>/App/Http/Requests/Admin/<Entity>/Store<Entity>Request.php`
- `Modules/<Module>/App/Http/Requests/Admin/<Entity>/Update<Entity>Request.php`
- `Modules/<Module>/App/Http/Requests/Tenant/<Entity>/Store<Entity>Request.php`
- `Modules/<Module>/App/Http/Requests/Tenant/<Entity>/Update<Entity>Request.php`
- `Modules/<Module>/App/Http/Requests/Api/<Entity>/Store<Entity>Request.php`
- `Modules/<Module>/App/Http/Requests/Api/<Entity>/Update<Entity>Request.php`

For each write endpoint:

- Add a complete JSON request body example.
- Include all accepted attributes.
- Use camelCase frontend-facing field names if the API accepts them.
- Preserve snake_case only where the actual API requires snake_case.
- Do not include server-controlled fields.
- Do not include `tenant_id` unless the endpoint explicitly and validly accepts it.
- Do not include authenticated actor IDs that are derived from auth context.
- Use realistic example values.
- Use enum values from real enum classes.

## Request Body Validation Notes

For each request body field, add frontend-facing validation notes in the request description.

Validation notes must include:

- Field name
- Type
- Required, nullable, optional, sometimes, prohibited, or conditional status
- Min/max limits
- Format rules
- Array/object shape
- File upload rules
- Relationship/existence rules
- Tenant-scoped uniqueness rules
- Enum allowed values
- Conditional rules such as `required_if`, `required_without`, `exclude_if`
- Money formatting rules where applicable
- Date/time format and timezone expectations if known

Example:

```text
Request body validation:

- name: required string, max 255 characters.
- slug: optional string, max 255 characters, unique per tenant.
- status: required integer. Allowed values: 1 = Active, 2 = Inactive.
- price: required decimal, minimum 0, format DECIMAL(10,2). Frontend should send a decimal string or fixed two-decimal value, not a floating-point calculation result.
- categoryId: required integer, must reference an existing category in the current tenant.
```

If validation is built dynamically in a request class, inspect helper methods and related classes before documenting it.

## Enums

For every enum-backed field:

1. Inspect the actual PHP enum class.
2. Use the enum's real backing values.
3. Use `label()` output where available.
4. Add the allowed values to:
   - Query parameter descriptions
   - Request body validation notes
   - Example request bodies
   - Endpoint descriptions where useful

Do not guess enum values from names.

Use this style:

```text
Allowed values: 1 = Pending, 2 = Approved, 3 = Rejected.
```

If an enum has helper methods such as `toArray()`, `getValues()`, `getNames()`, or `label()`, use them to confirm the public meaning of each value.

## Request Descriptions

Every request must have a clear, concise description useful to frontend developers.

Each description should include:

- What the endpoint does
- Which actor/surface uses it
- Required guard/auth context
- Required headers
- Tenant behavior
- Vendor workspace behavior, if relevant
- Important business rules
- Query filter notes for list endpoints
- Validation notes for write endpoints
- Expected high-level response shape

Use tenant-isolation language where relevant:

```text
Tenant-scoped endpoint. Resources are resolved only within the current tenant context. Cross-tenant resource access returns 404.
```

For vendor endpoints, include:

```text
Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must be approved.
```

For admin endpoints, include platform scope when relevant:

```text
Platform-admin endpoint. Requires admin authentication and the configured permission middleware for this action.
```

## Headers And Auth

Ensure auth and context headers are present and documented.

Admin endpoints:

- `Authorization: Bearer {{adminToken}}`

Tenant endpoints:

- `Authorization: Bearer {{tenantToken}}`
- Add tenant context headers only if the implementation requires them.

User endpoints:

- `Authorization: Bearer {{userToken}}` when authenticated.
- Guest endpoints should not require auth headers.

Vendor endpoints:

- `Authorization: Bearer {{vendorToken}}`
- `X-Tenant-ID: {{tenantId}}` where required for active tenant workspace selection.

Do not add auth headers to public endpoints unless the route middleware requires authentication.

## Path Variables

For every path parameter:

- Use a clear variable name.
- Add example values.
- Add a description.
- Mention whether the resource is tenant-scoped, vendor-scoped, or platform-scoped.

Example:

```text
product: Product identifier or slug, resolved only within the current tenant context.
```

## Response Notes

Where useful, describe the expected high-level response envelope.

This project commonly uses:

```json
{
  "data": {},
  "success": true,
  "statusCode": 200,
  "message": "..."
}
```

Do not fabricate exact response payloads unless confirmed from resources/controllers.

## Script Strategy

Prefer improving the existing Postman builder scripts instead of editing generated collection JSON manually.

If the scripts currently only build routes, enhance them conservatively so they can also capture or merge:

- Route metadata
- Folder organization
- Query params
- Request body examples
- Descriptions
- Validation notes
- Enum value notes

Keep script output deterministic:

- Stable ordering
- Stable folder names
- Stable request names
- Stable JSON formatting
- No duplicate requests

If full automation is too risky for a specific module, update the collection manually for that module and report why.

## Verification

After updating the collections:

1. Compare all Laravel routes against the Postman collections.
2. Verify no current API route is missing from the appropriate collection.
3. Verify no stale route remains.
4. Verify query params match model filters.
5. Verify request bodies match Form Request validation rules.
6. Verify enum values come from actual enum classes.
7. Verify JSON is valid.
8. Run only lightweight Postman validation/build scripts needed for this task.
9. Do not run the Laravel test suite unless explicitly instructed.

Useful verification targets may include:

- `documentation/postman/_verify_routes.cjs`
- Existing Postman build scripts
- JSON parsing/format checks
- Route-list comparison commands, if safe and already supported by the repo

## Final Report

When finished, report:

- Which collections were updated
- Which builder/verifier scripts were changed
- How route coverage was verified
- How filters were extracted
- How request bodies and validation notes were extracted
- How enum values were documented
- Any endpoints that could not be documented completely
- Any missing, ambiguous, or inconsistent validation/filter metadata discovered
- Any follow-up recommendations

Keep the final report concise, but include enough detail for a maintainer to trust the update.

## Quality Bar

The work is complete only when:

- Collections match the live API routes.
- Folder organization is consistent and easy to navigate.
- Frontend developers can understand request bodies without opening Laravel Form Request classes.
- Frontend developers can understand available list filters without opening model filter classes.
- Enum-backed fields show real allowed values.
- Tenant and vendor scoping rules are visible in descriptions.
- Generated JSON is valid.
- The update is deterministic and maintainable.
