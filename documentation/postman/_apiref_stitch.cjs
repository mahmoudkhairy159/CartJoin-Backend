// Assembles documentation/api-reference.md from head + generated listings + tail.
// Usage: node documentation/postman/_apiref_stitch.cjs   (after _gen_apiref.cjs)
const fs = require('fs');
const path = require('path');

const head = fs.readFileSync(__dirname + '/_apiref_head.md', 'utf8');
const tail = fs.readFileSync(__dirname + '/_apiref_tail.md', 'utf8');
const gen = fs.readFileSync(__dirname + '/_apiref_out.md', 'utf8');

const parts = gen.split(/^===== (\w+) =====$/m);
const blocks = {};
for (let i = 1; i < parts.length; i += 2) blocks[parts[i]] = parts[i + 1].replace(/^\n+/, '');

const surfaceHeaders = {
  ADMIN: [
    '## Admin API  `/api/admin/v1/`',
    '',
    '> Actor: platform admin. Auth via `{{adminToken}}` (guard `admin-api`) plus the',
    '> `permission:<key>` middleware stated per section. The admin is **global**: for',
    '> tenant-scoped resources, `tenantId` is a query filter (lists) or an explicit body',
    '> field (writes where noted) — the sanctioned Principle-I exception for this surface.',
  ].join('\n'),
  TENANT: [
    '## Tenant API  `/api/tenant/v1/`',
    '',
    '> Actor: tenant-admin. Auth via `{{tenantToken}}` (guard `tenant-api`) plus',
    '> `tenantPermission:<key>` middleware. `tenant_id` is **always** injected from the',
    '> authenticated tenant context — never send it in a request body. Cross-tenant',
    '> resource access returns 404, never 403.',
  ].join('\n'),
  USER: [
    '## User API  `/api/user/v1/`',
    '',
    '> Actor: end-customer (shopper). Auth via `{{userToken}}` (guard `user-api`) on',
    '> protected routes; public endpoints need no token and resolve the tenant from the',
    '> authenticated claim, a validated `X-Tenant-ID` header, or the storefront domain.',
    '> Buyer-scoped reads resolve ownership from the guard — a foreign id returns 404,',
    '> never 403.',
  ].join('\n'),
  VENDOR: [
    '## Vendor Admin API  `/api/vendor/v1/`',
    '',
    '> Actor: vendor-admin. Auth via `{{vendorToken}}` (guard `vendor-api`). **Every request outside',
    '> the Auth section requires the `X-Tenant-ID` header** selecting the active tenant workspace —',
    '> `ResolveVendorTenantMiddleware` validates it against an `approved` `tenant_vendors` row for',
    '> `(auth.vendor_id, tenant_id)`; a missing / invalid / non-approved workspace returns **404**',
    '> (anti-enumeration). All vendor-portal data is dual-scoped by `vendor_id` + the resolved',
    '> `tenant_id` (Constitution Principle IV). If a call 404s unexpectedly, a missing workspace',
    '> header is the first thing to check.',
  ].join('\n'),
};

// Preserved callouts from the previous hand-curated edition.
const rolesCallout = [
  '> **`permission_type` is asymmetric.** On **write** the `RolePermissionTypeCast` accepts either',
  '> the string (`all` / `custom`) or the int. On **read** the cast always returns the',
  '> `RolePermissionType` enum, which serializes to its **int** backing value: **`1 = ALL`,',
  '> `2 = CUSTOM`**. So `POST` may send `"all"`, but the role in the response — including the',
  '> `role` embedded in every login/`get-info` payload — carries `"permission_type": 1`. Clients',
  '> must compare against the int, not the string.',
  '>',
  '> `permissions` is an `array` cast: a flat list of permission-key strings, or `null`. When',
  '> `permission_type` is `ALL`, `Admin::hasPermission()` returns true for every key regardless of',
  '> the array\'s contents.',
].join('\n');

const userAuthCallout = [
  '> Disabled stubs (registered, return 404): `POST /auth/verification/verify`,',
  '> `POST /auth/verification/resend`, `POST /auth/phone/change/request`,',
  '> `POST /auth/phone/change/confirm`.',
].join('\n');

let admin = blocks.ADMIN;
admin = admin.replace('### Admins\n', rolesCallout + '\n\n### Admins\n');

let user = blocks.USER;
user = user.replace('### My Profile (Me)\n', userAuthCallout + '\n\n### My Profile (Me)\n');

const out = [
  head.replace(/[\s-]+$/, ''),
  '\n\n---\n\n',
  surfaceHeaders.ADMIN, '\n\n', admin.trim(), '\n\n---\n\n',
  surfaceHeaders.TENANT, '\n\n', blocks.TENANT.trim(), '\n\n---\n\n',
  surfaceHeaders.USER, '\n\n', user.trim(), '\n\n---\n\n',
  surfaceHeaders.VENDOR, '\n\n', blocks.VENDOR.trim(), '\n\n',
  tail.replace(/^\n+/, ''),
].join('');

const dest = path.join(__dirname, '..', 'api-reference.md');
fs.writeFileSync(dest, out);
console.log('written', dest, '-', out.split('\n').length, 'lines');
