// Generates Admin-APIs.postman_collection.json from actual routes (Modules admin-api guard)
// Run: node documentation/postman/_build_admin.cjs
const fs = require('fs');
const path = require('path');
const productReview = require('./_product_review.cjs');
const packing = require('./_packing.cjs');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{adminUrl}}/${segs.join('/')}`, host: ['{{adminUrl}}'], path: segs };
  if (opts.query) {
    out.query = opts.query.map(([k, v, d]) => ({ key: k, value: v, disabled: !!d }));
  }
  if (opts.v) {
    out.variable = Object.entries(opts.v).map(([k, val]) => ({ key: k, value: val }));
  }
  return out;
}
function req(method, p, { body, query, v, formdata, description } = {}) {
  const header = [JSON_HDR];
  let bodyObj;
  if (formdata) {
    bodyObj = { mode: 'formdata', formdata };
  } else if (body !== undefined) {
    header.push(CT_HDR);
    bodyObj = { mode: 'raw', raw: typeof body === 'string' ? body : JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } };
  }
  return {
    method,
    header,
    ...(bodyObj ? { body: bodyObj } : {}),
    url: url(p, { query, v }),
    ...(description ? { description } : {}),
  };
}
const item = (name, r) => ({ name, request: r });
const folder = (name, items, description) => ({ name, item: items, ...(description ? { description } : {}) });

// ---------------------------------------------------------------------------
// Registry-backed settings endpoints (Core `core_config` + Settings
// `settings_registry`). Both registries are read through the same
// Modules\Core\App\Support\ConfigRegistry and typed by the same
// Modules\Core\App\Enums\ConfigValueType, so the differences called out below
// are deliberate contract choices, not drift.
// ---------------------------------------------------------------------------
const CORE_CONFIG_BODY = {
  title_en: 'JoinCart Platform',
  title_ar: 'منصة جوين كارت',
  auth_user_phone_login_enabled: 1,
  auth_user_otp_resend_cooldown_seconds: 60,
};

const DESC_GET_CONFIGS = 'Core registry read (`config/core_config`) merged with persisted `core_configs` rows. Each entry returns `{key, type, value, validation, section, display_name}`; the `validation` array is the literal Laravel rule set, so the admin form can be generated and pre-validated from this response alone.\n\nCasting (`ConfigValueType::castNumeric`): `boolean` -> `0`/`1`, `number` -> float, `file` -> public URL, `string` -> raw. This is Core’s wire form and differs on purpose from the Settings surfaces, which emit canonical JSON booleans.';

const DESC_UPDATE_CONFIGS = 'Partial update — send ONLY the keys you are changing; keys absent from the body are left untouched.\n\n- Every key must exist in the `core_config` registry. An unregistered key is **422** (`The config key ":key" is not registered.`), one error per offending key. Never send extra fields (no `_method`, no UI-only keys).\n- Per-key rules come from that key’s own `validation` array, shared with `GET /configs`.\n- Booleans are declared `in:1,0`; values are normalised through `ConfigValueType::normalizeForStorage()` before storage, so `false` can never be persisted as an empty string.\n- An EMPTY body is a 200 no-op on this surface (unlike `/settings/platform`, which 422s).\n- Success is message-only: no `data` payload.';

const DESC_LIST_PLATFORM_SETTINGS = 'Every key registered in `settings_registry.platform` merged with its persisted `platform_settings` row, as a flat array of `{key, type, section, display_name, is_encrypted, value}`.\n\n`is_encrypted` keys (e.g. `payment_provider_shared_secret`) always return the mask `********` — never plaintext, on any surface including Admin. Values are canonically typed: `boolean` -> real JSON `true`/`false`, `number` -> int or float.\n\nCache-served (`settings:platform:all`) and invalidated synchronously on write.';

const DESC_UPDATE_PLATFORM_SETTINGS = 'Partial update of one or more registered platform keys.\n\n- Unknown key -> **422** (`The setting key ":key" is not registered.`). There is no free-form key/value path.\n- EMPTY body -> **422** (`At least one setting must be supplied.`) — differs from Core’s `PUT /configs`, which treats an empty body as a 200 no-op.\n- Booleans accept `true`/`false`, `1`/`0` or `"1"`/`"0"`; all normalise to `1`/`0` in storage.\n- Runs in a transaction, writes an old/new audit entry per key (encrypted values redacted), then forgets the affected cache keys.\n- Success is message-only: no `data` payload.';

const DESC_UPDATE_TENANT_SETTINGS = 'Platform Admin surface: may write ANY registered `settings_registry.tenant` key for the tenant named by `:id`. A `tenant_id` in the BODY is always stripped — the target tenant comes from the route only.\n\n- Unknown key -> 422; empty body -> 422.\n- `timezone` and `tax_rate` are DERIVED (from the shipping-origin country and the active tax row) and are deliberately unregistered: naming either one is a 422 unknown key. They are still returned on reads.\n- The `shipping_origin_country_id` / `_state_id` / `_city_id` trio is validated as a UNIT: send all three or none, state must belong to the country, city must belong to the state and country. Clearing the origin means sending all three as `null`.\n- Success is message-only: no `data` payload.';

// file formdata helpers
const imgFile = [{ key: 'image', type: 'file', src: [] }];
const importFile = [{ key: 'file', type: 'file', src: [] }];
const docFile = [{ key: 'path', type: 'file', src: [] }];

const collection = {
  info: {
    name: 'Admin APIs',
    description: [
      'Guard: admin-api  |  Base URL: {{adminUrl}}/v1  (resolves to /api/admin/v1/...)',
      '',
      'Sources: Modules/Auth, Modules/Admin, Modules/Core, Modules/Notification,',
      'Modules/Tenant (+TenantBranch), Modules/TenantAdmin, Modules/User, Modules/Area,',
      'Modules/Currency (global ISO 4217 currency catalog),',
      'Modules/SupportTicket, Modules/Faqs (tenant-scoped FAQ content),',
      'Modules/Tax (tenant-scoped tax rates),',
      'Modules/Brand (tenant-scoped product brands),',
      'Modules/Category (tenant-scoped, self-referencing product categories),',
      'Modules/Product (cross-tenant catalog moderation — admin is global),',
      'Modules/FlashSale (cross-tenant read + status moderation),',
      'Modules/Banner (cross-tenant banner moderation),',
      'Modules/Inventory (cross-tenant balance oversight — read-only),',
      'Modules/Settings (typed platform registry, any tenant\'s settings + export/import,',
      'feature flags).',
      '',
      'Auth: bearer token via {{adminToken}}.',
      '',
      'Field notes: login uses `identity` (email or username); reset/verify use `code` (not otp);',
      'FCM uses `token`/`device_id`. Translatable models accept `{locale}.name` per supported locale',
      '(en, ar). Import endpoints accept a multipart `file`.',
      '',
      'Commerce oversight on this surface (mostly read-only, cross-tenant): Order, Payment,',
      'Refund, OrderReturn, Shipping (shipments), ShippingProvider (global catalog CRUD),',
      'SettlementPayout (settlements/payouts), Commission, Coupon (full CRUD + moderation),',
      'Review (moderation), Loyalty/Wallet/GiftCard (aggregate oversight), Webhook (block/unblock),',
      'PriceList, AuditLog, Reports, Seo (read), Cms (read + moderate), Storefront (read),',
      'Search (query log). Cart, Wishlist and product Prices have NO admin surface — they live',
      'under tenant/user/vendor surfaces. Product exposes cross-tenant moderation routes here.'
    ].join('\n'),
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
  },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{adminToken}}', type: 'string' }] },
  item: [
    folder('Auth', [
      item('Login', req('POST', 'auth/login', { body: { identity: '{{adminEmail}}', password: '{{adminPassword}}' } })),
      item('Logout', req('POST', 'auth/logout')),
      item('Refresh Token', req('POST', 'auth/refresh-token')),
      item('Get Info', req('GET', 'auth/get-info')),
      item('Update Info', req('POST', 'auth/update-info', { body: { name: '', username: '', email: '', phone: '' } })),
      item('Update FCM Token', req('POST', 'me/update-fcm-token', { body: { token: '', device_id: '' } })),
      item('Get FCM Token', req('GET', 'me/get-fcm-token')),
      item('Change Password', req('POST', 'me/change-password', { body: { old_password: '{{adminPassword}}', password: '{{adminNewPassword}}', password_confirmation: '{{adminNewPassword}}' } })),
      item('Delete Account', req('DELETE', 'me/account')),
      item('Forgot Password', req('POST', 'forgot-password', { body: { email: '{{adminEmail}}' } })),
      item('Resend OTP Code', req('POST', 'resend-otp-code', { body: { email: '{{adminEmail}}' } })),
      item('Verify OTP Code', req('POST', 'verify-otp-code', { body: { email: '{{adminEmail}}', code: '' } })),
      item('Reset Password', req('POST', 'reset-password', { body: { email: '{{adminEmail}}', code: '', password: '', password_confirmation: '' } }))
    ]),
    folder('Permissions & Roles', [
      item('List Permissions', req('GET', 'permissions')),
      item('List Roles', req('GET', 'roles', { query: [['search', '', true]] })),
      item('Roles Dropdown', req('GET', 'roles/list-dropdown', { query: [['search', '', true]] })),
      item('All Roles (no pagination)', req('GET', 'roles/list', { query: [['search', '', true]] })),
      item('Get Role', req('GET', 'roles/:id', { v: { id: '1' } })),
      item('Create Role', req('POST', 'roles', { body: { 'en.name': '', 'en.description': '', permission_type: 'custom', permissions: [] } })),
      item('Update Role', req('PUT', 'roles/:id', { v: { id: '1' }, body: { 'en.name': '', permission_type: 'all', permissions: [] } })),
      item('Delete Role', req('DELETE', 'roles/:id', { v: { id: '1' } }))
    ]),
    folder('Admins', [
      item('List Admins', req('GET', 'admins', { query: [['search', '', true], ['isActive', '', true], ['roleId', '', true], ['blocked', '', true]] })),
      item('Admins Dropdown', req('GET', 'admins/list-dropdown', { query: [['search', '', true]] })),
      item('Get Admin', req('GET', 'admins/:id', { v: { id: '1' } })),
      item('Create Admin', req('POST', 'admins', { body: { name: '', username: '', email: '', phone: '+1234567890', birth_date: '', is_active: '1', blocked: '0', role_id: '1', password: '', password_confirmation: '' } })),
      item('Update Admin', req('PUT', 'admins/:id', { v: { id: '1' }, body: { name: '', email: '', phone: '', is_active: '1', blocked: '0', role_id: '1' } })),
      item('Delete Admin', req('DELETE', 'admins/:id', { v: { id: '1' } })),
      item('Deactivate Admin', req('POST', 'admins/:id/deactivate', { v: { id: '1' } })),
      item('Reactivate Admin', req('POST', 'admins/:id/reactivate', { v: { id: '1' } })),
      item('Toggle Admin Status', req('POST', 'admins/:id/toggle-status', { v: { id: '1' } })),
      item('Export Admins', req('POST', 'admins/export')),
      item('Import Admins', req('POST', 'admins/import', { formdata: importFile })),
      item('Validate Import Admins', req('POST', 'admins/import/validate', { formdata: importFile }))
    ], 'StoreAdminRequest: name, username, email, phone (+), birth_date, is_active, blocked, role_id, password, password_confirmation, image (multipart). Update is multipart when uploading image.'),
    folder('Users', [
      item('List Users', req('GET', 'users', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Users Dropdown', req('GET', 'users/list-dropdown', { query: [['search', '', true]] })),
      item('Tenant Users', req('GET', 'users/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get User', req('GET', 'users/:id', { v: { id: '1' } })),
      item('Create User', req('POST', 'users', { body: { name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0', tenant_id: '1' } })),
      item('Update User', req('PUT', 'users/:id', { v: { id: '1' }, body: { name: '', email: '', phone: '', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Delete User', req('DELETE', 'users/:id', { v: { id: '1' } })),
      item('Toggle User Active', req('POST', 'users/:id/toggle-is-active', { v: { id: '1' } })),
      item('Restore User Account', req('POST', 'users/:id/restore-account', { v: { id: '1' } })),
      item('Export Users', req('POST', 'users/export')),
      item('Import Users', req('POST', 'users/import', { formdata: importFile })),
      item('Validate Import Users', req('POST', 'users/import/validate', { formdata: importFile }))
    ], 'StoreUserRequest requires tenant_id. Password is strong-regex (min 8, upper/lower/digit/symbol).'),
    folder('Tenants', [
      item('List Tenants', req('GET', 'tenants', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Tenants Dropdown', req('GET', 'tenants/list-dropdown', { query: [['search', '', true]] })),
      item('Get Tenant', req('GET', 'tenants/:id', { v: { id: '1' } })),
      item('Create Tenant', req('POST', 'tenants', { body: { 'en.name': '', code: '', type: '1', is_active: '1', email: '', phone: '+1234567890' } })),
      item('Update Tenant', req('PUT', 'tenants/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', is_active: '1', email: '', phone: '' } })),
      item('Delete Tenant', req('DELETE', 'tenants/:id', { v: { id: '1' } })),
      item('Toggle Tenant Active', req('PUT', 'tenants/:id/toggle-is-active', { v: { id: '1' } })),
      item('Update Working Hours', req('PUT', 'tenants/update-working-hours/:id', { v: { id: '1' }, body: { working_days: [{ day: '1', is_open: '1', slots: [{ from: '09:00', to: '17:00' }] }] } })),
      item('Update Owners', req('PUT', 'tenants/update-owners/:id', { v: { id: '1' }, body: { owner_ids: [1] } })),
      item('Export Tenants', req('POST', 'tenants/export')),
      item('Import Tenants', req('POST', 'tenants/import', { formdata: importFile })),
      item('Validate Import Tenants', req('POST', 'tenants/import/validate', { formdata: importFile }))
    ], 'StoreTenantRequest: {locale}.name (required), code, type (TenantTypeEnum), is_active, email, phone (+), image. type is integer per TenantTypeEnum.'),
    folder('Tenant Admins', [
      item('List Tenant Admins', req('GET', 'tenant-admins', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Tenant Admins Dropdown', req('GET', 'tenant-admins/list-dropdown', { query: [['search', '', true]] })),
      item("Tenant's Admins", req('GET', 'tenant-admins/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get Tenant Admin', req('GET', 'tenant-admins/:id', { v: { id: '1' } })),
      item('Create Tenant Admin', req('POST', 'tenant-admins', { body: { tenant_id: '1', role_id: '1', name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Update Tenant Admin', req('PUT', 'tenant-admins/:id', { v: { id: '1' }, body: { role_id: '1', name: '', email: '', phone: '', is_active: '1', blocked: '0' } })),
      item('Delete Tenant Admin', req('DELETE', 'tenant-admins/:id', { v: { id: '1' } })),
      item('Deactivate Tenant Admin', req('POST', 'tenant-admins/:id/deactivate', { v: { id: '1' } })),
      item('Restore Tenant Admin Account', req('POST', 'tenant-admins/:id/restore-account', { v: { id: '1' } })),
      item('Export Tenant Admins', req('POST', 'tenant-admins/export')),
      item('Import Tenant Admins', req('POST', 'tenant-admins/import', { formdata: importFile })),
      item('Validate Import Tenant Admins', req('POST', 'tenant-admins/import/validate', { formdata: importFile }))
    ]),
    folder('Tenant Permissions & Roles', [
      item('List Tenant Permissions', req('GET', 'tenant-permissions')),
      item('List Tenant Roles', req('GET', 'tenant-roles', { query: [['search', '', true]] })),
      item('All Tenant Roles (no pagination)', req('GET', 'tenant-roles/all', { query: [['search', '', true], ['tenantId', '1', true]] })),
      item('Get Tenant Role', req('GET', 'tenant-roles/:id', { v: { id: '1' } })),
      item('Create Tenant Role', req('POST', 'tenant-roles', { body: { 'en.name': '', 'en.description': '', permission_type: 'custom', permissions: [] } })),
      item('Update Tenant Role', req('PUT', 'tenant-roles/:id', { v: { id: '1' }, body: { 'en.name': '', permission_type: 'all', permissions: [] } })),
      item('Delete Tenant Role', req('DELETE', 'tenant-roles/:id', { v: { id: '1' } }))
    ]),
    folder('Tenant Branches', [
      item('List Tenant Branches', req('GET', 'tenant-branches', { query: [['search', '', true]] })),
      item('Tenant Branches Dropdown', req('GET', 'tenant-branches/list-dropdown', { query: [['search', '', true]] })),
      item('Branches by Tenant', req('GET', 'tenant-branches/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Create Branch', req('POST', 'tenant-branches', { body: { en: { name: '' }, ar: { name: '' }, tenant_id: '1', address: { en: { address: '' }, ar: { address: '' }, type: 1, phone: '', latitude: 0, longitude: 0, city_id: null, state_id: null, country_id: null, postal_code: '' }, phone: '', email: '' } })),
      item('Update Branch', req('PUT', 'tenant-branches/:id', { v: { id: '1' }, body: { en: { name: '' }, ar: { name: '' }, address: { en: { address: '' }, ar: { address: '' }, type: 1, phone: '', latitude: 0, longitude: 0, city_id: null, state_id: null, country_id: null, postal_code: '' }, phone: '', email: '' } })),
      item('Delete Branch', req('DELETE', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Export Tenant Branches', req('POST', 'tenant-branches/export')),
      item('Import Tenant Branches', req('POST', 'tenant-branches/import', { formdata: importFile })),
      item('Validate Import Branches', req('POST', 'tenant-branches/import/validate', { formdata: importFile }))
    ], 'StoreTenantBranchRequest: {locale}.name (unique per tenant), tenant_id (create only — immutable afterwards, and not accepted by UpdateTenantBranchRequest), address{ {locale}.address (required, max 5000), type (nullable, BranchAddressType 1–4), phone, latitude (-90..90), longitude (-180..180), city_id, state_id, country_id, postal_code }, phone (+digits, 10-15), email. BranchAddress.address is TRANSLATABLE (branch_address_translations) — nested per locale under `address`. The former `label` field was removed. Responses include current-locale `address`, locale-keyed `address.translations`, and when loaded nested `city`/`state`/`country`. Branch `translations` is a locale-keyed map ({"en":{"name":…,"slug":…}}), NOT a list. Branches have no is_active state and no toggle-is-active route.'),
    folder('Currencies', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true], ['isActive', '', true], ['createdBy', '', true], ['updatedBy', '', true]] })),
      item('Currencies Dropdown', req('GET', 'currencies/list-dropdown', { query: [['search', '', true]] })),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } })),
      item('Create Currency', req('POST', 'currencies', { body: { 'en.name': '', 'ar.name': '', code: 'USD', symbol: '$', exchange_rate: '1.000000', is_active: '1' } })),
      item('Update Currency', req('PUT', 'currencies/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', code: 'USD', symbol: '$', exchange_rate: '1.000000', is_active: '1' } })),
      item('Delete Currency', req('DELETE', 'currencies/:id', { v: { id: '1' } })),
      item('Activate Currency', req('POST', 'currencies/:id/activate', { v: { id: '1' } })),
      item('Deactivate Currency', req('POST', 'currencies/:id/deactivate', { v: { id: '1' } }))
    ], 'Platform-level ISO 4217 reference data (not tenant-scoped). StoreCurrencyRequest: {locale}.name (required per supported locale), code (regex /^[A-Z]{3}$/, unique), symbol?, exchange_rate? (decimal:0,6, relative to USD), is_active?. created_by/updated_by stamped from auth (never sent). Currency is never hard-deleted in practice — deactivate via is_active=0; DELETE permitted for cleanup of an unreferenced row.'),
    folder('Geo / Areas', [
      item('List Countries', req('GET', 'area/countries', { query: [['search', '', true], ['isActive', '', true], ['currencyId', '', true], ['per_page', '15', true]] })),
      item('Countries Dropdown', req('GET', 'area/countries/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['currencyId', '', true]] })),
      item('Get Country', req('GET', 'area/countries/:country', { v: { country: '1' } })),
      item('Create Country', req('POST', 'area/countries', { body: { en: { name: '' }, ar: { name: '' }, code: '', phone_code: '', timezone: 'Africa/Cairo', currency_id: null, longitude: '', latitude: '', is_active: '1' } })),
      item('Update Country', req('PUT', 'area/countries/:country', { v: { country: '1' }, body: { en: { name: '' }, ar: { name: '' }, code: '', phone_code: '', timezone: 'Africa/Cairo', currency_id: null, longitude: '', latitude: '', is_active: '1' } })),
      item('Toggle Country Active', req('PATCH', 'area/countries/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Countries', req('GET', 'area/countries/export', { query: [['search', '', true], ['isActive', '', true], ['currencyId', '', true]] })),
      item('Delete Country', req('DELETE', 'area/countries/:country', { v: { country: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['search', '', true], ['isActive', '', true], ['code', '', true], ['countryId', '', true], ['per_page', '15', true]] })),
      item('States Dropdown', req('GET', 'area/states/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:state', { v: { state: '1' } })),
      item('Create State', req('POST', 'area/states', { body: { en: { name: '' }, ar: { name: '' }, country_id: '1', longitude: '', latitude: '', code: '', is_active: '1' } })),
      item('Update State', req('PUT', 'area/states/:state', { v: { state: '1' }, body: { en: { name: '' }, ar: { name: '' }, country_id: '1', longitude: '', latitude: '', code: '', is_active: '1' } })),
      item('Toggle State Active', req('PATCH', 'area/states/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export States', req('GET', 'area/states/export', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true]] })),
      item('Delete State', req('DELETE', 'area/states/:state', { v: { state: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true], ['stateId', '', true], ['per_page', '15', true]] })),
      item('Cities Dropdown', req('GET', 'area/cities/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true], ['stateId', '', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:city', { v: { city: '1' } })),
      item('Create City', req('POST', 'area/cities', { body: { en: { name: '' }, ar: { name: '' }, country_id: '1', state_id: '1', longitude: '', latitude: '', is_active: '1' } })),
      item('Update City', req('PUT', 'area/cities/:city', { v: { city: '1' }, body: { en: { name: '' }, ar: { name: '' }, country_id: '1', state_id: '1', longitude: '', latitude: '', is_active: '1' } })),
      item('Toggle City Active', req('PATCH', 'area/cities/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Cities', req('GET', 'area/cities/export', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true], ['stateId', '', true]] })),
      item('Delete City', req('DELETE', 'area/cities/:city', { v: { city: '1' } }))
    ], [
      'Platform-wide geography reference data — global, NOT tenant-scoped (no tenant_id column, by design). Full CRUD on the admin surface.',
      '',
      'Permissions (config/acl.php): {countries,states,cities}.{show,create,update,destroy,export}.',
      'show also gates list-dropdown; update also gates toggle-is-active. countries.export was missing',
      'from the catalog until 023-area-audit — the route always carried the middleware, so it denied',
      'every admin unconditionally.',
      '',
      'Store/Update bodies are nested per supported locale ({"en":{"name":""},"ar":{"name":""}}) —',
      'name is required for EVERY locale returned by core()->getSupportedLanguagesKeys(). countries.code',
      'is unique; states.code is nullable; longitude/latitude are required strings; is_active is in:0,1.',
      'countries.currency_id is optional (nullable|exists:currencies,id). List/show return currency_id',
      'plus nested currency (or null). country_id/state_id must exist. Update requests carry the same',
      'rule set as store.',
      '',
      'Admin reads bypass App\\Scopes\\ActiveScope, so inactive rows ARE visible here (unlike the',
      'tenant/vendor/user surfaces). Country filters: search (translated name LIKE), isActive,',
      'currencyId. State/city filters: search, isActive, code (states), countryId, stateId. Export',
      'streams an xlsx via BaseExportFile and accepts the same filters; it returns a 400 JSON',
      'envelope when the filtered set is empty. Countries export includes a Currency Code column.'
    ].join('\n')),
    folder('Core (Dashboard, Config, Tags, Colors)', [
      item('Get Configs', req('GET', 'configs', { description: DESC_GET_CONFIGS })),
      item('Update Configs', req('PUT', 'configs', { body: CORE_CONFIG_BODY, description: DESC_UPDATE_CONFIGS })),
      item('Tenant Terms', req('GET', 'configs/tenant-terms')),
      item('Client Terms', req('GET', 'configs/client-terms')),
      item('List Tags', req('GET', 'tags', { query: [['search', '', true]] })),
      item('Tags Dropdown', req('GET', 'tags/list-dropdown', { query: [['search', '', true]] })),
      item('Get Tag', req('GET', 'tags/:id', { v: { id: '1' } })),
      item('Create Tag', req('POST', 'tags', { body: { name: '', is_active: '1' } })),
      item('Update Tag', req('PUT', 'tags/:id', { v: { id: '1' }, body: { name: '', is_active: '1' } })),
      item('Delete Tag', req('DELETE', 'tags/:id', { v: { id: '1' } })),
      item('List Colors', req('GET', 'colors', { query: [['search', '', true]] })),
      item('Colors Dropdown', req('GET', 'colors/list-dropdown', { query: [['search', '', true]] })),
      item('Get Color', req('GET', 'colors/:id', { v: { id: '1' } })),
      item('Create Color', req('POST', 'colors', { body: { code: '#000000', 'en.title': '', 'ar.title': '' } })),
      item('Update Color', req('PUT', 'colors/:id', { v: { id: '1' }, body: { code: '#000000', 'en.title': '', 'ar.title': '' } })),
      item('Delete Color', req('DELETE', 'colors/:id', { v: { id: '1' } }))
    ], [
      'Core is platform-wide reference data — Colors, Tags and CoreConfig are NOT tenant-scoped.',
      'Configs: UpdateCoreConfigRequest validates keys dynamically against config(core_config) —',
      'send only the keys you want to change. Permissions: configs.show (index), configs.update (PUT).',
      'tenant-terms / client-terms are unauthenticated (no guard) and return the localized',
      'privacy_policy / terms_of_services / cancellation_policy trio for the current locale.',
      '',
      'Tags: NOT translatable — StoreTagRequest takes a plain `name` (unique on tags.name) plus',
      'is_active (in:1,0). created_by/updated_by are stamped from auth. Permissions: tags.{show,create,update,destroy}.',
      '',
      'Colors: translatable via {locale}.title (required per supported locale: en, ar) plus `code`',
      '(the swatch value, e.g. #000000). Permissions: colors.{show,create,update,destroy}.'
    ].join('\n')),
    folder('Support Tickets', [
      item('List Support Tickets', req('GET', 'support-tickets', { query: [['search', '', true], ['status', '', true], ['priority', '', true], ['tenantId', '', true], ['creatorType', '', true], ['creatorId', '', true], ['assignedType', '', true], ['assignedId', '', true], ['reviewedBy', '', true]] })),
      item('Export Support Tickets', req('GET', 'support-tickets/export', { query: [['search', '', true]] })),
      item('Get Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Update Support Ticket', req('PUT', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3, assigned_id: null, assigned_type: null } })),
      item('Patch Support Ticket', req('PATCH', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3, assigned_id: null, assigned_type: null } }))
    ], 'status/priority are int-backed tinyInteger enums. SupportTicketStatus: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. SupportTicketPriority: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response or status is supplied. PATCH is a verb alias of the same PUT update (identical UpdateSupportTicketRequest).'),
    folder('FAQs', [
      item('List FAQs', req('GET', 'faqs', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['faqCategoryId', '', true]] })),
      item('FAQ Categories Dropdown', req('GET', 'faq-categories/list-dropdown', { query: [['search', '', true]] })),
      item('Reorder FAQs', req('PUT', 'faqs/reorder', { body: { ids: [1, 2, 3] } })),
      item('Export FAQs', req('GET', 'faqs/export', { query: [['search', '', true]] })),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Create FAQ', req('POST', 'faqs', { body: { 'en.question': '', 'en.answer': '', 'ar.question': '', 'ar.answer': '', tenant_id: '1', faq_category_id: null, sort_order: '0', is_active: '1' } })),
      item('Update FAQ', req('PUT', 'faqs/:id', { v: { id: '1' }, body: { 'en.question': '', 'en.answer': '', 'ar.question': '', 'ar.answer': '', faq_category_id: null, sort_order: '0', is_active: '1' } })),
      item('Toggle FAQ Active', req('PATCH', 'faqs/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete FAQ', req('DELETE', 'faqs/:id', { v: { id: '1' } })),
      item('List FAQ Categories', req('GET', 'faq-categories', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true]] })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } })),
      item('Create FAQ Category', req('POST', 'faq-categories', { body: { 'en.name': '', 'ar.name': '', tenant_id: '1', sort_order: '0', is_active: '1' } })),
      item('Update FAQ Category', req('PUT', 'faq-categories/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', sort_order: '0', is_active: '1' } })),
      item('Toggle FAQ Category Active', req('PATCH', 'faq-categories/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export FAQ Categories', req('GET', 'faq-categories/export', { query: [['search', '', true]] })),
      item('Delete FAQ Category', req('DELETE', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'FAQs are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreFaqRequest/StoreFaqCategoryRequest). {locale}.question + {locale}.answer required per supported locale (en, ar). is_active is tinyInteger (0/1). reorder accepts an ordered ids array and rewrites sort_order. toggleIsActive flips is_active. faq_category_id is nullable.'),
    folder('Brands', [
      item('List Brands', req('GET', 'brands', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['websiteUrl', '', true]] })),
      item('Brands Dropdown', req('GET', 'brands/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true]] })),
      item('Export Brands', req('GET', 'brands/export', { query: [['search', '', true]] })),
      item('Get Brand', req('GET', 'brands/:id', { v: { id: '1' } })),
      item('Create Brand', req('POST', 'brands', { formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'tenant_id', value: '1' }, { key: 'website_url', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile] })),
      item('Update Brand', req('PUT', 'brands/:id', { v: { id: '1' }, formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'website_url', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile] })),
      item('Toggle Brand Active', req('PATCH', 'brands/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Brand', req('DELETE', 'brands/:id', { v: { id: '1' } }))
    ], 'Brands are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreBrandRequest). {locale}.name required per supported locale (en, ar); {locale}.description optional. slug auto-generated by eloquent-sluggable. image is a multipart file upload (logo). website_url nullable URL. is_active is tinyInteger (0/1). toggleIsActive flips is_active.'),
    folder('Categories', [
      item('List Categories', req('GET', 'category/categories', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['parentId', '', true], ['dateRange', '', true]] })),
      item('Categories Dropdown', req('GET', 'category/categories/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['parentId', '', true]] })),
      item('Category Tree', req('GET', 'category/categories/tree', { query: [['tenant_id', '1', false]] })),
      item('Export Categories', req('GET', 'category/categories/export', { query: [['search', '', true]] })),
      item('Get Category', req('GET', 'category/categories/:id', { v: { id: '1' } })),
      item('Create Category', req('POST', 'category/categories', { formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'tenant_id', value: '1' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile, { key: 'icon', type: 'file', src: [] }] })),
      item('Update Category', req('PUT', 'category/categories/:id', { v: { id: '1' }, formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile, { key: 'icon', type: 'file', src: [] }] })),
      item('Toggle Category Active', req('PATCH', 'category/categories/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Category', req('DELETE', 'category/categories/:id', { v: { id: '1' } }))
    ], 'Categories are tenant-scoped and self-referencing (parent_id, adjacency list). Admin is global — tenant_id must be supplied on create (StoreCategoryRequest). {locale}.name + {locale}.slug required per supported locale (en, ar), unique per (tenant, locale, slug); {locale}.meta_title/meta_description/description optional. parent_id nullable, must reference an existing category (and not itself on update). image/icon are multipart file uploads. is_active is tinyInteger (0/1). toggleIsActive flips is_active. tree returns the nested subtree (any depth) for ?tenant_id=...'),
    folder('Taxes', [
      item('List Taxes', req('GET', 'taxes', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['countryId', '', true]] })),
      item('Taxes Dropdown', req('GET', 'taxes/list-dropdown', { query: [['search', '', true]] })),
      item('Export Taxes', req('GET', 'taxes/export', { query: [['search', '', true]] })),
      item('Get Tax', req('GET', 'taxes/:tax', { v: { tax: '1' } })),
      item('Create Tax', req('POST', 'taxes', { body: { 'en.name': '', 'ar.name': '', tenant_id: '1', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Update Tax', req('PUT', 'taxes/:tax', { v: { tax: '1' }, body: { 'en.name': '', 'ar.name': '', tenant_id: '1', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Toggle Tax Active', req('PATCH', 'taxes/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Tax', req('DELETE', 'taxes/:tax', { v: { tax: '1' } }))
    ], 'Taxes are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreTaxRequest). {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. Export streams an xlsx via the TaxesExport (BaseExportFile).'),
    folder('Products (cross-tenant moderation)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['tenantId', '', true], ['vendorId', '', true], ['brandId', '', true], ['categoryId', '', true], ['isFeatured', '', true], ['dateRange', '', true]] })),
      item('Get Product', req('GET', 'product/products/:id', { v: { id: '1' } })),
      item('Publication Review', req('GET', 'product/products/:id/review', { v: { id: '1' } })),
      item('Older Publication Receipts', req('GET', 'product/products/:id/review/events', { v: { id: '1' }, query: [['before_id', '', true]] })),
      item('Approve Product Publication', req('POST', 'product/products/:id/publish', { v: { id: '1' }, ...productReview })),
      item('Return Product for Correction', req('POST', 'product/products/:id/reject', { v: { id: '1' }, ...productReview })),
      item('Withdraw Product Publication', req('POST', 'product/products/:id/unpublish', { v: { id: '1' } })),
      item('Create Product', req('POST', 'product/products', { body: { tenant_id: '1', 'en.name': '', 'ar.name': '', type: '1', status: '1', sku: '', slug: '', weight_unit: '1' } })),
      item('Update Product', req('PUT', 'product/products/:id', { v: { id: '1' }, body: { tenant_id: '1', 'en.name': '', type: '1', status: '1', sku: '', slug: '', weight_unit: '1' } })),
      item('Delete Product', req('DELETE', 'product/products/:id', { v: { id: '1' } }))
    ], 'Cross-tenant catalog moderation. Admin is global — tenant_id MUST be supplied on create/update (StoreProductRequest admin variant). type ∈ ProductType (1=simple, 2=variable). status ∈ ProductStatus (1=draft, 2=active, 3=inactive, 4=archived, 5=under_review). weight_unit ∈ WeightUnit (1=g, 2=kg, 3=lb). Permissions: catalog.products.show (index/show), catalog.products.destroy (delete). Variants, images, attributes and pricing have NO admin surface — they live under tenant-api / vendor-api / user-api.'),
    folder('Flash Sales (cross-tenant moderation)', [
      item('List Flash Sales', req('GET', 'flash-sales', { query: [['search', '', true], ['tenantId', '', true], ['status', '', true], ['dateRange', '', true]] })),
      item('Get Flash Sale', req('GET', 'flash-sales/:id', { v: { id: '1' } })),
      item('Update Flash Sale', req('PUT', 'flash-sales/:id', { v: { id: '1' }, body: { status: '2', name: { en: '', ar: '' }, description: { en: '' }, slug: { en: '' }, starts_at: '', ends_at: '' } }))
    ], 'Cross-tenant read + status moderation only (no create/destroy on the admin surface). UpdateFlashSaleRequest: status ∈ FlashSaleStatus (1=draft, 2=active, 3=ended, 4=cancelled), starts_at/ends_at nullable dates (ends > starts), name/description/slug are translatable arrays keyed by locale. image is multipart (jpeg/png/webp, max 5MB). Permissions: flash-sales.show, flash-sales.update. Flash sale PRODUCT items have NO admin surface — they are tenant-managed.'),
    folder('Banners (cross-tenant moderation)', [
      item('List Banners', req('GET', 'banners', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['placement', '', true], ['dateRange', '', true]] })),
      item('Get Banner', req('GET', 'banners/:id', { v: { id: '1' } })),
      item('Create Banner', req('POST', 'banners', { formdata: [{ key: 'tenant_id', value: '1', type: 'text' }, { key: 'en.title', value: '', type: 'text' }, { key: 'ar.title', value: '', type: 'text' }, { key: 'en.subtitle', value: '', type: 'text' }, { key: 'ar.subtitle', value: '', type: 'text' }, { key: 'en.description', value: '', type: 'text' }, { key: 'ar.description', value: '', type: 'text' }, { key: 'link_url', value: '', type: 'text' }, { key: 'link_target', value: '_self', type: 'text' }, { key: 'placement', value: '1', type: 'text' }, { key: 'sort_order', value: '0', type: 'text' }, { key: 'is_active', value: '1', type: 'text' }, { key: 'starts_at', value: '', type: 'text' }, { key: 'ends_at', value: '', type: 'text' }, { key: 'image', type: 'file', src: [] }, { key: 'mobile_image', type: 'file', src: [] }] })),
      item('Update Banner', req('PUT', 'banners/:id', { v: { id: '1' }, formdata: [{ key: 'tenant_id', value: '1', type: 'text' }, { key: 'en.title', value: '', type: 'text' }, { key: 'ar.title', value: '', type: 'text' }, { key: 'en.subtitle', value: '', type: 'text' }, { key: 'ar.subtitle', value: '', type: 'text' }, { key: 'en.description', value: '', type: 'text' }, { key: 'ar.description', value: '', type: 'text' }, { key: 'link_url', value: '', type: 'text' }, { key: 'link_target', value: '_self', type: 'text' }, { key: 'placement', value: '1', type: 'text' }, { key: 'sort_order', value: '0', type: 'text' }, { key: 'is_active', value: '1', type: 'text' }, { key: 'starts_at', value: '', type: 'text' }, { key: 'ends_at', value: '', type: 'text' }, { key: 'image', type: 'file', src: [] }, { key: 'mobile_image', type: 'file', src: [] }] })),
      item('Toggle Banner Active', req('PATCH', 'banners/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Banner', req('DELETE', 'banners/:id', { v: { id: '1' } }))
    ], 'Cross-tenant moderation. Admin is global — tenant_id MUST be supplied on create/update (StoreBannerRequest admin variant). Multipart: {locale}.title required per supported locale (en, ar); {locale}.subtitle/description optional. image + mobile_image are multipart files. link_url nullable URL; link_target ∈ _self|_blank|_parent|_top. placement ∈ BannerPlacement (1=homepage_hero, 2=homepage_promo, 3=category_top, 4=product_page_side, 5=popup, 6=sidebar_sticky). is_active tinyInteger (0/1). starts_at/ends_at nullable dates. Permissions: banners.{show,create,update,destroy}.'),
    folder('Coupons', [
      item('List Coupons', req('GET', 'coupons', { query: [['search', '', true], ['tenantId', '', true], ['type', '', true], ['isActive', '', true], ['active', '', true], ['firstOrderOnly', '', true], ['valueRange', '', true], ['dateRange', '', true], ['per_page', '10', true]] })),
      item('Create Coupon', req('POST', 'coupons', { body: { 'en.name': '', 'en.description': '', 'ar.name': '', 'ar.description': '', tenant_id: '1', code: 'SUMMER10', type: 'percentage', value: '10.00', min_order_amount: '100.00', max_discount_amount: '50.00', usage_limit_global: 1000, usage_limit_per_user: 1, is_active: '1', is_stackable: '0', first_order_only: '0', starts_at: '2026-08-01', ends_at: '2026-08-31', product_ids: [], category_ids: [] } })),
      item('Show Coupon', req('GET', 'coupons/:id', { v: { id: '1' } })),
      item('Update Coupon', req('PUT', 'coupons/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', tenant_id: '1', code: 'SUMMER10', type: 'fixed', value: '25.00', is_active: '1', is_stackable: '0', first_order_only: '0', starts_at: '', ends_at: '', product_ids: [], category_ids: [] } })),
      item('Delete Coupon', req('DELETE', 'coupons/:id', { v: { id: '1' } })),
      item('Coupon Redemptions', req('GET', 'coupons/:id/redemptions', { v: { id: '1' }, query: [['search', '', true], ['userId', '', true], ['orderId', '', true], ['status', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '10', true]] })),
      item('Export Coupons', req('GET', 'coupons/export', { query: [['search', '', true], ['tenantId', '', true], ['type', '', true], ['isActive', '', true], ['active', '', true], ['expired', '', true], ['firstOrderOnly', '', true], ['valueRange', '', true], ['dateRange', '', true]] }))
    ], [
      'Cross-tenant coupon management (REQ-042-001/007). The admin guard is unscoped, so tenant_id IS',
      'body-sourced here: required on create, optional on update (reassigns the coupon — product/category',
      'restrictions are then validated against that tenant).',
      '',
      'Guard admin-api. Permissions: coupons.show (index/show), coupons.create, coupons.update,',
      'coupons.destroy, coupons.redemptions.show, coupons.export.',
      '',
      'type is a STRING enum (CouponType): percentage | fixed | free_shipping — documented exception to',
      'the int-backed convention, matching the coupons.type column. value: required numeric min 0, and',
      '<= 100 when type=percentage (422 otherwise). code: max 64, regex ^[A-Za-z0-9_-]+$, uppercased',
      'server-side, unique per tenant. {locale}.name required per supported locale (en, ar).',
      'is_active (required) / is_stackable / first_order_only: in:0,1. starts_at/ends_at nullable dates',
      '(ends after starts). usage_limit_global/usage_limit_per_user: integer min 1.',
      'min_order_amount/max_discount_amount: nullable numeric min 0.',
      '',
      'List filters (camelCase, whitelisted in CouponController): search (code/name/slug), tenantId,',
      'type, isActive, active (is_active=1 AND window live now), firstOrderOnly, valueRange[min,max],',
      'dateRange[from,to]; per_page default 10. Export accepts the same set PLUS expired (window closed)',
      'and streams an xlsx (throttled 10/min), returning a 400 JSON envelope when the set is empty.',
      '',
      'DELETE is refused 422 when the coupon has any redemptions (financial history). Redemption status:',
      'pending | confirmed | released (string enum; released does not count against usage caps).'
    ].join('\n')),
    folder('Reviews (cross-tenant oversight)', [
      item('List Reviews', req('GET', 'reviews', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['productId', '', true], ['userId', '', true], ['rating', '', true], ['isVerifiedPurchase', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Review', req('GET', 'reviews/:review', { v: { review: '1' } })),
      item('Hide Review (platform takedown)', req('DELETE', 'reviews/:review', { v: { review: '1' } }))
    ], [
      'Cross-tenant abuse-pattern oversight over product reviews — read-mostly by design: moderation',
      'decisions belong to the tenant; the platform only takes content down marketplace-wide.',
      '',
      'Guard admin-api. Permissions: reviews.show (index/show), reviews.reject (destroy — the takedown).',
      '',
      'status is an int-backed tinyInteger enum (ReviewStatus): 1 = Pending, 2 = Approved,',
      '3 = Rejected, 4 = Hidden. DELETE is a platform-level takedown: it hides the review from every',
      'storefront (status -> hidden) without deleting the underlying data.',
      '',
      'List filters (camelCase, via ReviewFilter): search (title/body/author name/email), status,',
      'tenantId, productId, userId, rating (1-5), isVerifiedPurchase (bool), dateRange[from,to];',
      'per_page default 15. Show loads images + responses.'
    ].join('\n')),
    folder('SEO Oversight', [
      item('List SEO Redirects', req('GET', 'seo/redirects', { query: [['search', '', true], ['tenantId', '', true], ['type', '', true], ['isActive', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show SEO Redirect', req('GET', 'seo/redirects/:redirect', { v: { redirect: '1' } })),
      item('List SEO Meta Overrides', req('GET', 'seo/meta', { query: [['search', '', true], ['tenantId', '', true], ['entityType', '', true], ['entityId', '', true], ['noindex', '', true], ['dateRange', '', true], ['per_page', '15', true]] }))
    ], [
      'Read-only cross-tenant oversight of tenant SEO data — mutations are the tenant\'s responsibility',
      'and live on the tenant surface; the admin surface only reads.',
      '',
      'Guard admin-api. Permissions: seo.redirects.show (redirect index/show), seo.meta.show (meta index).',
      '',
      'Redirect type is int-backed but carries real HTTP codes (recorded convention exception):',
      '301 = Moved Permanently, 302 = Found. Meta entityType (SeoEntityType): 1 = Product,',
      '2 = Category, 3 = Page, 4 = Brand. noindex is boolean.',
      '',
      'Filters (camelCase): redirects — search (from_path/to_path), tenantId, type, isActive,',
      'dateRange[from,to]; meta — search (title/canonical_url), tenantId, entityType, entityId,',
      'noindex, dateRange[from,to]. per_page default 15 on both lists.'
    ].join('\n')),
    folder('Storefront Settings', [
      item('Show Storefront Settings', req('GET', 'storefront/settings', { query: [['tenant_id', '1', false]] }))
    ], [
      'Read-only platform-admin oversight of any tenant\'s storefront settings (REQ-073-001). The tenant',
      'is selected via the required ?tenant_id= query param — a sanctioned Principle-I exception for the',
      'platform-admin surface (matching Banner / Settings). Missing or non-positive tenant_id returns 422.',
      '',
      'Guard admin-api. Permission: storefront.settings.show. No write routes exist on this surface.',
      '',
      'Response carries announcement bar (enabled/text/url), maintenance mode + message, cookie consent,',
      'footer copyright, social_links, custom_css, favicon/logo/og-default image URLs and the home_config',
      'section block.'
    ].join('\n')),
    folder('Search Query Log', [
      item('List Search Queries', req('GET', 'search/query-log', { query: [['search', '', true], ['tenantId', '', true], ['zeroResultsOnly', '', true], ['dateRange', '', true], ['per_page', '15', true]] }))
    ], [
      'Cross-tenant search analytics: what customers searched across every tenant\'s storefront,',
      'optionally narrowed to one tenant (REQ-037-005). Useful for spotting dead-end queries worth',
      'improving indexing or merchandising for.',
      '',
      'Guard admin-api. Permission: search-query-log.show.',
      '',
      'Filters (camelCase, whitelisted in SearchController): tenantId, zeroResultsOnly (bool — filters',
      'to result_count = 0), dateRange[from,to] (must be an array); per_page default 15.'
    ].join('\n')),
    folder('Audit Logs', [
      item('List Audit Logs', req('GET', 'audit-logs', { query: [['search', '', true], ['tenantId', '', true], ['event', '', true], ['subjectType', '', true], ['subjectId', '', true], ['causerType', '', true], ['causerId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Audit Log', req('GET', 'audit-logs/:id', { v: { id: '1' } })),
      item('Export Audit Logs', req('GET', 'audit-logs/export', { query: [['search', '', true], ['tenantId', '', true], ['event', '', true], ['subjectType', '', true], ['subjectId', '', true], ['causerType', '', true], ['causerId', '', true], ['dateRange', '', true]] }))
    ], [
      'Cross-tenant activity/audit trail (spatie-activitylog-style table with nullable tenant_id —',
      'platform events carry NULL, so the table is never auto-scoped; admin is global).',
      '',
      'Guard admin-api. Permissions: audit-logs.show (index/show), audit-logs.export.',
      '',
      'Filters (camelCase, via AuditLogFilter): search (description/log_name/event/subject_type),',
      'tenantId, event, subjectType + subjectId (what was acted on), causerType + causerId (who acted),',
      'dateRange[from,to]. A snake_case tenant_id query param is explicitly stripped by the controller —',
      'use camelCase tenantId. per_page default 15; rows come back with subject + causer preloaded.',
      '',
      'Export is a JSON collection (NOT an xlsx), capped at 10000 rows and sharing the list filters.',
      'The show route constrains {id} to numeric ids.'
    ].join('\n')),
    folder('Reports', [
      item('Run Report', req('GET', 'reports/:type', { v: { type: 'revenue' }, query: [['period', 'daily', true], ['from', '2026-08-01', true], ['to', '2026-08-14', true]] })),
      item('Run Profit Report', req('GET', 'reports/:type', { v: { type: 'profit' }, query: [['period', 'daily', true], ['from', '2026-08-01', true], ['to', '2026-08-14', true]] })),
      item('Run Refunds Report', req('GET', 'reports/:type', { v: { type: 'refunds' }, query: [['period', 'daily', true], ['from', '2026-08-01', true], ['to', '2026-08-14', true]] })),
      item('Queue Report Export', req('POST', 'reports/:type/export', { v: { type: 'revenue' }, query: [['period', 'daily', true], ['from', '2026-08-01', true], ['to', '2026-08-14', true]] })),
      item('Report Export Status', req('GET', 'reports/exports/:jobId', { v: { jobId: '{{$guid}}' } })),
      item('Download Private Report Export', req('GET', 'reports/exports/:jobId/download', { v: { jobId: '{{$guid}}' } }))
    ], [
      'Platform-wide commerce report snapshots. The admin surface passes no tenant/vendor scope, so every',
      'report aggregates all tenants.',
      '',
      'Guard admin-api. Permissions: reports.show (run), reports.export (queue export); export-status is',
      'auth-only (no separate permission key).',
      '',
      'Registered {type} values (ReportsServiceProvider generators): revenue, orders, inventory,',
      'coupons, payments, shipping, products, users, refunds, profit. Admin snapshots pass',
      'tenant_id = NULL and aggregate across every tenant.',
      '',
      'Added 2026-09-04: refunds + profit; revenue now nets refunds. Payload shapes (money = bcmath',
      'strings; full definitions in documentation/modules/reports.md):',
      '- revenue: {paid_total, refunded_total, net_revenue, payment_count} — paid_total is',
      '  SUM(payments.amount) captured in range, refunded_total is succeeded refunds SETTLED in',
      '  range, net_revenue = paid_total - refunded_total. products rows also gain `refunded`.',
      '- refunds: {refund_count, by_status{pending|manual_pending|succeeded|failed},',
      '  by_destination{original_payment|wallet}, refunded_total, pending_total,',
      '  credit_note_count, credit_note_total} — population is refunds CREATED in range;',
      '  refunded_total is measured on settlement so it reconciles with revenue/profit.',
      '- profit: {gross_sales, refunds, net_sales, discounts, tax_collected, shipping_collected,',
      '  commission_earned, commission_reversed, commission_adjustments, net_commission,',
      '  vendor_payable, platform_profit, first_party_sales, tenant_profit, order_count,',
      '  refund_count} — gross_sales keys on orders.paid_at with payment_status in',
      '  paid|partial_refund|refunded; net_commission = commission_earned + commission_adjustments;',
      '  vendor_payable = net_sales - net_commission; tenant_profit = net_commission +',
      '  first_party_sales (vendor-less catalog lines).',
      '',
      'period = granularity: daily | weekly | monthly (default daily; anything else is 422). from/to:',
      'YYYY-MM-DD dates (default from = today, to = from; from > to is 422).',
      '',
      'A run returns the stored EXACT snapshot for that (type, granularity, window) — there is no match',
      'it responds {available: false, reason: "not_yet_available"} instead of computing live. Export',
      'enqueues ExportReportJob on the `exports` queue and returns {job_id}; poll exports/{jobId} —',
      'status is cached for 24h, and an unknown jobId or another actor\'s job is a 404.'
    ].join('\n')),
    folder('Dashboard Widgets', [
      item('Show Dashboard Widget', req('GET', 'dashboard/widgets/:key', { v: { key: 'overview' }, query: [['period', 'today', true]] }))
    ], [
      'Cached platform dashboard widgets (Modules/Dashboard). Guard admin-api; permission dashboard.show.',
      '',
      'Admin widget keys (DashboardService KEYS[admin-api]): overview, payment_health,',
      'vendor_approvals, support — any other {key} is a 404. period (WidgetRequest): today | 7d | 30d,',
      'default today.',
      '',
      'overview carries platform-wide revenue, orders, tenants, vendors, failed_payments,',
      'pending_vendor_approvals and open_support_tickets for the period; the other keys slice their',
      'matching metric. Responses are cached (config dashboard.cache_ttl_seconds, default 300s) and',
      'include key/period/available/data/generated_at/cache_ttl_seconds.'
    ].join('\n')),
    folder('CMS Moderation (cross-tenant)', [
      item('List CMS Pages', req('GET', 'cms/pages', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['dateRange', '', true], ['per_page', '10', true]] })),
      item('Get CMS Page', req('GET', 'cms/pages/:id', { v: { id: '1' } })),
      item('Moderate CMS Page (force archive)', req('POST', 'cms/pages/:id/moderate', { v: { id: '1' } })),
      item('List Navigation Menus', req('GET', 'cms/navigation-menus', { query: [['search', '', true], ['location', '', true], ['isActive', '', true], ['tenantId', '', true], ['dateRange', '', true], ['per_page', '10', true]] })),
      item('Get Navigation Menu', req('GET', 'cms/navigation-menus/:id', { v: { id: '1' } })),
      item('Moderate Navigation Menu (deactivate)', req('POST', 'cms/navigation-menus/:id/moderate', { v: { id: '1' } })),
      item('List Content Blocks', req('GET', 'cms/content-blocks', { query: [['search', '', true], ['type', '', true], ['isActive', '', true], ['tenantId', '', true], ['dateRange', '', true], ['per_page', '10', true]] })),
      item('Get Content Block', req('GET', 'cms/content-blocks/:id', { v: { id: '1' } })),
      item('Moderate Content Block (deactivate)', req('POST', 'cms/content-blocks/:id/moderate', { v: { id: '1' } }))
    ], [
      'Platform moderation surface for tenant-owned CMS content (REQ-043-005): cross-tenant reads plus',
      'one moderate action per entity. There is deliberately NO create/update/delete here — the platform',
      'never authors a tenant\'s pages, menus, or blocks; it can only take policy-violating content off',
      'the public surface. Guard admin-api; permissions cms-pages.{show,moderate},',
      'content-blocks.{show,moderate}, navigation-menus.{show,moderate}.',
      '',
      'moderate takes NO request body. On pages it forces status to archived regardless of the current',
      'state, bypassing tenant transition rules (the tenant can restore archived → draft to revise);',
      'CmsPageStatus: 1=draft, 2=published, 3=archived. On content blocks and navigation menus it',
      'flips is_active to 0 — idempotent, moderating an already-inactive record is a no-op.',
      'ContentBlockType (list filter): 1=html, 2=text, 3=markdown.',
      '',
      'Filters per entity (camelCase, tenantId is a filter — admin is global): pages search/status/',
      'tenantId/dateRange; menus search/location/isActive/tenantId/dateRange; blocks search/type/',
      'isActive/tenantId/dateRange. per_page defaults to 10.'
    ].join('\n')),
    folder('Commissions (cross-tenant)', [
      item('List Commissions', req('GET', 'commissions', { query: [['search', '', true], ['tenantId', '', true], ['vendorId', '', true], ['orderId', '', true], ['orderItemId', '', true], ['currencyId', '', true], ['status', '', true], ['resolutionSource', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Commission', req('GET', 'commissions/:commission', { v: { commission: '1' } })),
      item('Commission Reports', req('GET', 'commissions/reports', { query: [['tenant_id', '1', false], ['from', '', true], ['to', '', true]] })),
      item('List Commission Adjustments', req('GET', 'commission-adjustments', { query: [['search', '', true], ['tenantId', '', true], ['vendorId', '', true], ['orderId', '', true], ['orderItemId', '', true], ['refundId', '', true], ['orderItemCommissionId', '', true], ['currencyId', '', true], ['type', '', true], ['actorType', '', true], ['actorId', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Create Commission Adjustment', req('POST', 'commission-adjustments', { body: { tenant_id: '1', vendor_id: '1', currency_id: '1', amount: '25.50', type: '3', reason: 'Corrected commission after invoice dispute', order_id: null, order_item_id: null, order_item_commission_id: null, metadata: {} } }))
    ], [
      'Platform view over per-order-item commission records plus permissioned cross-tenant adjustments',
      '(Modules/Commission). Every adjustment is audit-logged via the actor morph (actor stamped from',
      'auth — never sent). Guard admin-api; permissions commission.show (commissions + adjustments',
      'lists/show), commission.report (reports), commission.adjust (create adjustment).',
      '',
      'Commission status filter (CommissionStatus): 1=pending, 2=available, 3=settled, 4=reversed;',
      'resolutionSource is a short STRING (product_rule, category_rule, vendor_rule, tenant_rule,',
      'vendor_contract, platform_default, config_default). amountRange/dateRange take [from, to] arrays.',
      '',
      'reports REQUIRES tenant_id in v1 — omitting it returns only a message (cross-tenant aggregation',
      'is not supported); from/to are optional dates. Response: by_vendor, by_category, take_rate,',
      'clawback_ratio.',
      '',
      'StoreCommissionAdjustmentRequest: tenant_id/vendor_id/currency_id required; amount a decimal',
      'STRING (max 2dp, non-zero); type int limited to manual types — 3=correction, 4=goodwill,',
      '5=manual (1=refund and 2=return are system-only and rejected); reason is REQUIRED for those',
      'three types (max 2000); order/order_item/order_item_commission ids and metadata optional.'
    ].join('\n')),
    folder('Loyalty (admin oversight)', [
      item('Loyalty Platform Overview', req('GET', 'loyalty/overview')),
      item('Loyalty Reconciliation', req('GET', 'loyalty/reconciliation', { query: [['tenant_id', '', true]] })),
      item('Loyalty Risk Alerts', req('GET', 'loyalty/risk-alerts', { query: [['tenant_id', '', true], ['status', '', true], ['per_page', '15', true]] }))
    ], [
      'Read-only platform oversight of tenant loyalty programs (Modules/Loyalty) — liabilities,',
      'reconciliation, and fraud/abuse risk alerts. No writes exist on the admin surface. Guard',
      'admin-api; per-route permissions: loyalty.programs.show-all (overview), loyalty.reconcile',
      '(reconciliation), loyalty.risk-monitor (risk-alerts).',
      '',
      'overview returns per-tenant point liability (outstanding/reserved/available/negative) for every',
      'tenant that has a loyalty program — it reads no filter params. reconciliation re-checks each',
      'tenant\'s ledger and returns {tenants_checked, mismatches, results}; optional tenant_id (note:',
      'snake_case) narrows it. risk-alerts pages loyalty_risk_alerts with tenant_id, status',
      '(LoyaltyRiskAlertStatus: 1=open, 2=investigating, 3=resolved, 4=dismissed) and per_page',
      '(default 15).'
    ].join('\n')),
    folder('Wallet (admin oversight)', [
      item('Wallet Platform Overview', req('GET', 'wallet/overview', { query: [['tenant_id', '', true], ['currency_id', '', true]] })),
      item('List Wallet Reconciliation Cases', req('GET', 'wallet/reconciliation-cases', { query: [['search', '', true], ['status', '', true], ['severity', '', true], ['per_page', '15', true]] })),
      item('Get Wallet Reconciliation Case', req('GET', 'wallet/reconciliation-cases/:case', { v: { case: '{{$guid}}' } })),
      item('Freeze Wallet Account', req('POST', 'wallet/accounts/:account/freeze', { v: { account: '{{$guid}}' }, body: { tenant_id: '1', reason_code: 'compliance_hold', note: 'Pending KYC review' } })),
      item('Unfreeze Wallet Account', req('POST', 'wallet/accounts/:account/unfreeze', { v: { account: '{{$guid}}' }, body: { tenant_id: '1', reason_code: 'kyc_cleared', note: '' } }))
    ], [
      'Platform-admin store-credit wallet surface (Modules/Wallet, T056/T057): aggregate liability',
      'oversight plus compliance freeze/unfreeze. Nothing else is exposed here — credits/debits/',
      'adjustments live on the tenant surface. Guard admin-api; permissions wallet.overview.show,',
      'wallet.reconciliation.show, wallet.accounts.compliance-freeze, wallet.accounts.compliance-unfreeze.',
      '',
      'overview aggregates wallet_accounts (optionally narrowed by tenant_id / currency_id):',
      'total_posted_liability, total_held, total_available, account counts, open reconciliation cases.',
      'Case filters: status (1=open, 2=investigating, 3=resolved, 4=dismissed), severity (1=low,',
      '2=medium, 3=high, 4=critical), per_page clamped 1-100. {case} and {account} are UUID public ids,',
      'NOT integer primary keys (whereUuid on the routes).',
      '',
      'freeze/unfreeze take tenant_id (required — the platform admin names the owning tenant),',
      'reason_code (required, max 64) and note (max 2000); the acting admin is recorded as the actor.',
      'Freeze is only valid from ACTIVE, unfreeze only from FROZEN (422 state conflict otherwise).'
    ].join('\n')),
    folder('Webhooks (admin oversight)', [
      item('List Webhooks', req('GET', 'webhooks', { query: [['search', '', true], ['tenantId', '', true], ['isActive', '', true], ['event', '', true], ['blocked', '', true], ['disabled', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('List Webhook Deliveries', req('GET', 'webhooks/deliveries', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['tenantWebhookId', '', true], ['eventType', '', true], ['deliveryId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Webhook Delivery', req('GET', 'webhooks/:webhook/deliveries/:delivery', { v: { webhook: '1', delivery: '1' } })),
      item('Block Webhook', req('POST', 'webhooks/:webhook/block', { v: { webhook: '1' }, body: { reason: 'Suspected data exfiltration endpoint' } })),
      item('Unblock Webhook', req('POST', 'webhooks/:webhook/unblock', { v: { webhook: '1' } }))
    ], [
      'Cross-tenant oversight of tenant webhook subscriptions and their delivery history',
      '(Modules/Webhook). Subscription CRUD/rotation stays on the tenant surface — the platform can',
      'only inspect and block. Guard admin-api; permissions webhook-deliveries.show (all three GETs),',
      'webhooks.block, webhooks.unblock.',
      '',
      'Webhook filters: search (url LIKE), tenantId, isActive, event (JSON-contains one subscribed',
      'event key), blocked=1 (blocked_at set), disabled=1 (disabled_at set), dateRange. Delivery',
      'filters: search (event_type LIKE), status — int 1=pending, 2=delivered, 3=failed, 4=exhausted,',
      '5=cancelled, or an uppercase name like FAILED — tenantId, tenantWebhookId, eventType, deliveryId',
      '(public UUID). {delivery} in the detail route may be the numeric id OR the UUID public_id.',
      '',
      'block takes a required reason (max 500) and PROHIBITS tenant_id in the body; it sets is_active=0',
      'plus blocked_at/blocked_by_admin_id/block_reason. unblock takes no body and clears the block',
      'stampers only — it does NOT re-activate the subscription; the tenant flips is_active back itself.'
    ].join('\n')),
    folder('Orders (cross-tenant oversight)', [
      item('List Orders', req('GET', 'orders', { query: [['search', '', true], ['status', '', true], ['paymentStatus', '', true], ['shippingStatus', '', true], ['tenantId', '', true], ['userId', '', true], ['currencyId', '', true], ['couponId', '', true], ['vendorId', '', true], ['vendor_id', '1', true], ['amountRange', '', true], ['dateRange', '', true]] })),
      item('Show Order', req('GET', 'orders/:id', { v: { id: '1' } }))
    ], [
      'Read-only cross-tenant order book oversight (Modules/Order). Admin is global — tenantId is a',
      'filter, not a fixed scope. Guard admin-api + permission orders.show (route group).',
      '',
      'List eager-loads user, vendor, items, statusHistory; show additionally loads addresses and notes.',
      'Every order belongs to at most one vendor (orders.vendor_id, added 2026-09-05; NULL = the order',
      'holds tenant/platform-owned products); the resource exposes vendor_id plus an embedded',
      'vendor {id, name, slug} object on list and show (null when vendor_id is null).',
      'Filters (OrderFilter, camelCase keys): search (order_number, coupon_code, buyer name/email/phone,',
      'tenant name/code), status, paymentStatus, shippingStatus, tenantId, userId, currencyId, couponId,',
      'vendor_id / vendorId (orders owned by that vendor — matches the direct orders.vendor_id column,',
      'no longer derived via order_items.product; e.g. vendor_id=1), amountRange + dateRange (two-element arrays:',
      'amountRange[0]=10.00&amountRange[1]=500.00, dateRange[0]=2026-01-01&dateRange[1]=2026-12-31).',
      '',
      'NOTE: these enums are STRING-backed, not integers — status: pending | confirmed | processing |',
      'shipped | delivered | cancelled | refund_requested | refunded; paymentStatus: pending |',
      'awaiting_confirmation | pending_approval | paid | failed | refunded | partial_refund;',
      'shippingStatus: pending | processing | shipped | delivered | returned.',
      '',
      'per_page is NOT read on this surface — the admin index always paginates at the service default',
      '(15); only the standard ?page= works. All writes (status transitions, cancel) live on the',
      'tenant-api / user-api surfaces.'
    ].join('\n')),
    folder('Payments (cross-tenant oversight)', [
      item('List Payments', req('GET', 'payments', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['orderId', '', true], ['userId', '', true], ['paymentIntentId', '', true], ['provider', '', true], ['currencyId', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Payment', req('GET', 'payments/:payment', { v: { payment: '1' } }))
    ], [
      'Read-only cross-tenant payment transaction oversight (Modules/Payment). Guard admin-api +',
      'permission payments.transactions.show. Admin is genuinely global here — narrowing uses the',
      'tenantId filter, never a header.',
      '',
      'Filters (PaymentFilter): search (provider, provider_transaction_id), status, tenantId, orderId,',
      'userId (resolved through the order — payment rows carry no user_id), paymentIntentId, provider,',
      'currencyId, amountRange, dateRange (two-element arrays). per_page read (default 15).',
      '',
      'status is STRING-backed: pending | awaiting_confirmation | pending_approval | paid | failed |',
      'refunded | partial_refund. provider values are gateway codes (cod, bank_transfer, paymob,',
      'system_credit). Gateways, intents and webhook handling have NO admin surface.'
    ].join('\n')),
    folder('Refunds (cross-tenant oversight)', [
      item('List Refunds', req('GET', 'refunds', { query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['paymentId', '', true], ['tenantId', '', true], ['per_page', '15', true]] })),
      item('Show Refund', req('GET', 'refunds/:refund', { v: { refund: '1' } }))
    ], [
      'Read-only, cross-tenant refund visibility (Modules/Refund). Guard admin-api + permission',
      'refunds.show. Admin is global — tenantId is a filter, not a fixed scope. Refund execution',
      '(approve/reject, gateway calls) lives on the tenant surface.',
      '',
      'Filters (RefundFilter): search (provider_refund_id / reason / failure_reason + order.order_number',
      '+ payment.provider_transaction_id + tenant name/code), status (int: 1 = Pending, 2 = Manual',
      'Pending, 3 = Succeeded, 4 = Failed), orderId, paymentId, tenantId. per_page read (default 15).',
      'Show eager-loads items + statusHistory; unknown id returns 404.',
      '',
      'RefundDestination exists on the model (1 = original payment method, 2 = wallet store credit)',
      'but is not a list filter.'
    ].join('\n')),
    folder('Invoices (cross-tenant oversight)', [
      item('List Invoices', req('GET', 'invoices', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Invoice', req('GET', 'invoices/:invoice', { v: { invoice: '1' } })),
      item('Invoice Sequence Integrity Report', req('GET', 'invoice-sequences/integrity', { query: [['tenant_id', '', true]] }))
    ], [
      'Read-only, cross-tenant invoice visibility (Modules/Invoice). Guard admin-api; permission',
      'invoices.show (list/show), invoices.export (integrity report). Admin is global — no id is',
      'ever 404\'d for being cross-tenant here; tenantId is a filter, not a fixed scope. Issuance,',
      'cancellation, and credit notes are tenant/system driven — this surface has no writes.',
      '',
      'status is an INT enum: 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled, 6=credited,',
      '7=partially_credited.',
      '',
      'Integrity report: per (tenant_id, series, period), compares invoice_number_sequences.',
      'last_number against the actual issued-document count for that period, flagging a numbering',
      'gap without trusting last_number as its own source of truth. Optional ?tenant_id scopes to',
      'one tenant; omitted returns every tenant\'s sequences.'
    ].join('\n')),
    folder('Returns (cross-tenant oversight)', [
      item('List Returns', req('GET', 'returns', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['orderId', '', true], ['userId', '', true], ['refundMethod', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Return', req('GET', 'returns/:return', { v: { return: '1' } }))
    ], [
      'Read-only, cross-tenant RMA oversight (Modules/OrderReturn). Guard admin-api + permission',
      'returns.show. A return is a tenant commercial decision — the platform observes; every write',
      'path (approve, reject, receive, restock) lives on the tenant surface. Admin is global —',
      'tenantId is a filter, not a fixed scope.',
      '',
      'Filters (ReturnRequestFilter): search (return_number, reason, notes), status, tenantId, orderId,',
      'userId, refundMethod, dateRange (two-element array). per_page read (default 15).',
      '',
      'status is int-backed (ReturnStatus): 1 = Pending, 2 = Approved, 3 = Rejected, 4 = Received,',
      '5 = Restocked, 6 = Refunded, 7 = Exchanged. refundMethod (ReturnRefundMethod): 1 = original',
      'payment, 2 = store credit, 3 = exchange. Show eager-loads items, shipments, statusHistory.'
    ].join('\n')),
    packing({ folder, item, req }, 'admin'),
    folder('Shipments (cross-tenant oversight)', [
      item('List Shipments', req('GET', 'shipments', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['orderId', '', true], ['vendorId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Shipment', req('GET', 'shipments/:shipment', { v: { shipment: '1' } }))
    ], [
      'Read-only cross-tenant shipment oversight (Modules/Shipping). Guard admin-api; intended',
      'permission key shipments.show (Modules/Shipping config/acl.php) — note the controller applies',
      'it via an adminPermission: alias that is not registered in bootstrap/app.php (flagged in the',
      'module audit; route-level guard may need fixing before relying on the permission check).',
      '',
      'Filters (ShipmentFilter): search (carrier, tracking_number), status, tenantId, orderId,',
      'vendorId, dateRange (two-element array). per_page read (default 10 via the shared',
      'BaseController::handleIndex). List eager-loads tenant, shippingMethod, vendor, events.',
      '',
      'status is int-backed (ShipmentStatus): 1 = Pending, 2 = Picked, 3 = Packed, 4 = Dispatched,',
      '5 = In Transit, 6 = Delivered, 7 = Returned. Labels, rates and zones are tenant/vendor-managed',
      'with no admin surface.'
    ].join('\n')),
    folder('Shipping Providers', [
      item('List Shipping Providers', req('GET', 'shipping-providers', { query: [['search', '', true], ['supportsLabels', '', true], ['supportsTracking', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Shipping Provider', req('GET', 'shipping-providers/:id', { v: { id: '1' } })),
      item('Create Shipping Provider', req('POST', 'shipping-providers', { body: { code: 'aramex', name: 'Aramex', status: '1', supports_labels: true, supports_tracking: true } })),
      item('Update Shipping Provider', req('PUT', 'shipping-providers/:id', { v: { id: '1' }, body: { name: 'Aramex Global', status: '1', supports_labels: true } })),
      item('Delete Shipping Provider', req('DELETE', 'shipping-providers/:id', { v: { id: '1' } }))
    ], [
      'Platform-level carrier catalog (Modules/ShippingProvider) — global, NOT tenant-scoped (tenants',
      'link to providers through tenant_shipping_providers, managed on the tenant surface). Full CRUD',
      'on the admin surface. Guard admin-api + permissions shipping-providers.{show,create,update,destroy}.',
      '',
      'StoreShippingProviderRequest: code (required, string, max 64, globally unique), name (required,',
      'string, max 255), status (sometimes, int in:0,1), supports_labels / supports_tracking (sometimes,',
      'boolean). Update carries the same rules with every field optional and code unique-ignore-self.',
      'Create returns 201, update/delete return message envelopes.',
      '',
      'List filters are whitelisted by the controller to search (code, name), supportsLabels,',
      'supportsTracking, dateRange. per_page read (default 10). NOTE: the filter class also defines a',
      'status method, but the controller whitelist does not forward it — status filtering is dead on',
      'this index. Provider credentials, rate quotes and labels have NO admin surface.'
    ].join('\n')),
    folder('Settlements & Payouts', [
      item('Show Settlement', req('GET', 'settlements/:settlement', { v: { settlement: '1' }, description: 'Permission: settlements.show-all. Cross-tenant statement totals, vendor_name, currency_code, lines_count and lines_summary (all eight line types; amount is a decimal string). Unknown settlement: 404.' })),
      item('List Settlement Lines', req('GET', 'settlements/:settlement/lines', { v: { settlement: '1' }, query: [['lineType', '1', true], ['search', '', true], ['per_page', '15', true], ['page', '1', true]], description: 'Permission: settlements.show-all. Ordered by effective_at then id ascending. per_page defaults to 15, clamped to 1?100. data contains data[] and pagination {total, per_page, current_page, last_page, from, to}. Unknown settlement: 404.' })),
      item('List Settlements', req('GET', 'settlements', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['vendorId', '', true], ['currencyId', '', true], ['settlementNumber', '', true], ['periodFrom', '', true], ['periodTo', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('List Payouts', req('GET', 'payouts', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['vendorId', '', true], ['settlementId', '', true], ['currencyId', '', true], ['payoutNumber', '', true], ['transferReference', '', true], ['staleProcessing', '', true], ['paidMissingEvidence', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Hold Payout', req('POST', 'payouts/:payout/hold', { v: { payout: '1' }, body: { reason: 'Bank dispute opened, verifying transfer evidence' } })),
      item('Release Payout', req('POST', 'payouts/:payout/release', { v: { payout: '1' } }))
    ], [
      'Vendor money reconciliation on the admin surface (Modules/SettlementPayout). Guard admin-api;',
      'permissions: settlements.show-all (list/detail/lines), payouts.reconcile (list payouts),',
      'payouts.hold (hold AND release). No settlement generation or approval is exposed here — those',
      'live on the tenant surface. Admin is global — tenantId/vendorId are filters, not scopes.',
      '',
      'Settlement filters (SettlementFilter): search (tenant name/code), status, tenantId, vendorId,',
      'currencyId, settlementNumber, periodFrom, periodTo, dateRange. Ordered by period_end desc;',
      'eager-loads lines. status (SettlementStatus): 1 = Generating, 2 = Closed, 3 = Approved,',
      '4 = Payout Pending, 5 = Paid, 6 = Disputed, 7 = Failed.',
      '',
      'Payout filters (PayoutFilter): search (provider, provider_reference), status, tenantId,',
      'vendorId, settlementId, currencyId, payoutNumber, transferReference, plus two reconciliation',
      'helpers — staleProcessing (hours: payouts stuck in PROCESSING longer than N hours) and',
      'paidMissingEvidence (flag: pass 1 — paid payouts with no transfer_reference), amountRange,',
      'dateRange. Ordered by created_at desc; eager-loads settlement. status (PayoutStatus):',
      '1 = Pending, 2 = Processing, 3 = Held, 4 = Paid, 5 = Failed, 6 = Cancelled. per_page read on',
      'both lists (default 15).',
      '',
      'Hold: reason is required (string, 3-2000). Allowed only from PENDING or PROCESSING — anything',
      'else returns 422 invalid-transition; writes hold_reason/held_at/held_by (morph to the admin)',
      'and records a HELD payout_event. Release takes no body and is allowed only from HELD, moving',
      'the payout back to PENDING. Unknown payout id returns 404.'
    ].join('\n')),
    folder('Price Lists & User Groups (cross-tenant oversight)', [
      item('List Price Lists', req('GET', 'price-lists', { query: [['search', '', true], ['tenantId', '', true], ['userGroupId', '', true], ['currencyId', '', true], ['isActive', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Price List', req('GET', 'price-lists/:id', { v: { id: '1' } })),
      item('List User Groups', req('GET', 'user-groups', { query: [['search', '', true], ['tenantId', '', true], ['isDefault', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show User Group', req('GET', 'user-groups/:id', { v: { id: '1' } }))
    ], [
      'Cross-tenant read-only oversight of tenant pricing structures (Modules/PriceList). All',
      'create/update/delete lives on the tenant surface; the platform admin only inspects. Guard',
      'admin-api + permissions price_lists.show / user_groups.show (applied in the controller',
      'constructors). Admin is global — tenantId is a filter the admin may pass, not a stamp from auth.',
      '',
      'PriceList filters (PriceListFilter): search (list name or tenant name/code), tenantId,',
      'userGroupId, currencyId, isActive (0/1), dateRange. List eager-loads tenant + currency with an',
      'items count; show adds the full items relation. per_page read (default 10).',
      '',
      'UserGroup filters (UserGroupFilter): search (name, description, tenant name/code), tenantId,',
      'isDefault (0/1), dateRange. List/show eager-load tenant with a users count.'
    ].join('\n')),
    folder('Export/Import Job Polling', [
      item('Check Admins Export Status', req('GET', 'admins/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Admins Export', req('GET', 'admins/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Admins Import Validation Status', req('GET', 'admins/import/validate/:job/status', { v: { job: '{{$guid}}' } })),
      item('Check Users Export Status', req('GET', 'users/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Users Export', req('GET', 'users/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Users Import Validation Status', req('GET', 'users/import/validate/:job/status', { v: { job: '{{$guid}}' } })),
      item('Check Tenants Export Status', req('GET', 'tenants/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Tenants Export', req('GET', 'tenants/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Tenants Import Validation Status', req('GET', 'tenants/import/validate/:job/status', { v: { job: '{{$guid}}' } })),
      item('Check Tenant Branches Export Status', req('GET', 'tenant-branches/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Tenant Branches Export', req('GET', 'tenant-branches/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Tenant Branches Import Validation Status', req('GET', 'tenant-branches/import/validate/:job/status', { v: { job: '{{$guid}}' } })),
      item('Check Tenant Admins Export Status', req('GET', 'tenant-admins/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Tenant Admins Export', req('GET', 'tenant-admins/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Tenant Admins Import Validation Status', req('GET', 'tenant-admins/import/validate/:job/status', { v: { job: '{{$guid}}' } })),
      item('Check Vendors Export Status', req('GET', 'vendors/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download Vendors Export', req('GET', 'vendors/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Check Vendors Import Validation Status', req('GET', 'vendors/import/validate/:job/status', { v: { job: '{{$guid}}' } }))
    ], [
      'Async export/import job polling (PERF-001) for admins, users, tenants, tenant-branches,',
      'tenant-admins and vendors. Long-running work never executes in-request: the POST endpoint dispatches a queued',
      'job on the exports queue and returns 202 Accepted with { job_id, status: "QUEUED",',
      'estimated_count }; you then poll .../export/{job}/status and, once COMPLETED, stream the xlsx',
      'from .../export/{job}/download. Replace :job with the job_id (a UUID public id).',
      '',
      'Feeding POST endpoints (already in the Admins / Users / Tenants / Tenant Branches / Tenant Admins / Vendors',
      'folders): POST admins/export + admins/import/validate; POST users/export +',
      'users/import/validate; POST tenants/export + tenants/import/validate; POST',
      'tenant-branches/export + tenant-branches/import/validate; POST tenant-admins/export +',
      'tenant-admins/import/validate; POST vendors/export +',
      'vendors/import/validate. Import-validate (preview) jobs poll the import validate status route;',
      'they have no download — the completed status carries the preview payload instead.',
      '',
      'Status payload: { job_id, status, requested_at, completed_at } plus expires_at + row_count',
      '(export) or preview (import validation) once COMPLETED, or error once FAILED. status is one of',
      'QUEUED, PROCESSING, COMPLETED, FAILED, EXPIRED. Jobs are requester-scoped — an admin can only',
      'read jobs they dispatched — and missing/unowned/unfinished/expired jobs return a 404 JSON',
      'envelope, never a file leak. Completed workbooks expire; the download 404s after expiry.',
      '',
      'Permissions (guard admin-api): admins.export / admins.import, users.export / users.import,',
      'tenants.export / tenants.import, tenant-branches.export / tenant-branches.import,',
      'tenant-admins.export / tenant-admins.import, vendors.export / vendors.import. NOTE:',
      'vendor-admins POST /export still dispatches a queued job without polling routes on the admin surface.'
    ].join('\n')),
    folder('Inventory Balances (cross-tenant)', [
      item('List Inventory Balances', req('GET', 'inventory/balances', { query: [['search', '', true], ['tenantId', '', true], ['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] }))
    ], 'Cross-tenant read-only balance oversight. Admin sees across tenants — tenantId is a filter, not a fixed scope. lowStock filters to balances at/below their threshold. Permission: inventory.balances.show. Locations, adjustments, and movements have NO admin surface — they are tenant/vendor-managed.'),
    folder('Import Templates', [
      item('List Import Templates', req('GET', 'import-templates')),
      item('Download Import Template', req('GET', 'import-templates/:key', { v: { key: 'users' } }))
    ]),
    folder('Notifications', [
      item('List Notifications', req('GET', 'notifications', { query: [['user_type', '', true], ['status', '', true], ['type', '', true], ['search', '', true], ['isBroadcast', '', true], ['per_page', '15', false]] })),
      item('Get Notification', req('GET', 'notifications/:id', { v: { id: '1' } })),
      item('Update Notification', req('PUT', 'notifications/:id', { v: { id: '1' }, body: { status: 'pending', topic_id: null, translations: { en: { title: '', message: '' }, ar: { title: '', message: '' } } } })),
      item('Delete Notification', req('DELETE', 'notifications/:id', { v: { id: '1' } })),
      item('Mark as Read', req('POST', 'notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('Mark All as Read', req('POST', 'notifications/mark-all-as-read', { body: { user_id: 1, user_type: 'Modules\\User\\App\\Models\\User' } })),
      item('Statistics Overview', req('GET', 'notifications/statistics/overview')),
      item('Send Notification', req('POST', 'notifications/send-notification', { body: { user_type: 1, user_ids: [1], channels: ['database', 'email'], type: 'custom', translations: { en: { title: '', message: '' }, ar: { title: '', message: '' } } } })),
      item('Resend Notification', req('POST', 'notifications/:id/resend', { v: { id: '1' }, body: { locale: 'en' } })),
      item('My Notifications', req('GET', 'me/notifications', { query: [['per_page', '15', false]] })),
      item('My Mark as Read', req('POST', 'me/notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('My Mark All as Read', req('POST', 'me/notifications/mark-all-as-read'))
    ], 'Multi-channel messaging (database/email/sms/fcm). Permissions: notifications.show (index/show/statistics), notifications.update (update/mark-as-read/mark-all-as-read), notifications.destroy (delete), notifications.send, notifications.resend. The `/me/notifications/*` routes are the admin\'s OWN inbox — recipient-scoped by (user_id, user_type) and auth-only, no permission key. List is pinned to channel=database (email/sms/fcm rows are delivery artefacts of the same message, not separate list entries). send-notification: user_type is a NotificationUserType int (1=customer, 2=tenant_admin, 3=admin, 4=vendor_admin); omit user_ids to broadcast to every user of that type. translations is a locale-keyed map ({en:{title,message}}), and title/message fall back to the request locale\'s translation. statistics/overview returns {total,sent,pending,failed,read,unread} from ONE aggregate query. Resend only accepts notifications with status failed|pending — anything else returns 422. The debug-only POST /notifications/test endpoint has been removed.'),
    folder('Vendors', [
      item('List Vendors', req('GET', 'vendors', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Vendors Dropdown', req('GET', 'vendors/list-dropdown', { query: [['search', '', true]] })),
      item('Get Vendor', req('GET', 'vendors/:id', { v: { id: '1' } })),
      item('Create Vendor', req('POST', 'vendors', { body: { 'en.name': '', 'en.description': '', slug: '', email: '', phone: '+1234567890', website: '', is_active: '1' } })),
      item('Update Vendor', req('PUT', 'vendors/:id', { v: { id: '1' }, body: { 'en.name': '', email: '', phone: '', website: '', is_active: '1' } })),
      item('Delete Vendor', req('DELETE', 'vendors/:id', { v: { id: '1' } })),
      item('Toggle Vendor Active', req('PUT', 'vendors/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Vendors', req('POST', 'vendors/export')),
      item('Import Vendors', req('POST', 'vendors/import', { formdata: importFile })),
      item('Validate Import Vendors', req('POST', 'vendors/import/validate', { formdata: importFile }))
    ], 'StoreVendorRequest: {locale}.name (required), slug/email unique, phone (+), logo (multipart). Slug auto-generated from name when omitted.'),
    folder('Vendor Admins', [
      item('List Vendor Admins', req('GET', 'vendor-admins', { query: [['search', '', true], ['vendorId', '', true], ['roleId', '', true], ['isActive', '', true], ['isOwner', '', true], ['per_page', '10', true]] })),
      item('Vendor Admins by Vendor', req('GET', 'vendor-admins/vendor/:vendorId', { v: { vendorId: '1' }, query: [['search', '', true], ['roleId', '', true], ['isActive', '', true], ['isOwner', '', true], ['per_page', '15', true]] })),
      item('Get Vendor Admin', req('GET', 'vendor-admins/:id', { v: { id: '1' } })),
      item('Create Vendor Admin', req('POST', 'vendor-admins', { body: { vendor_id: '1', role_id: '1', name: 'Vendor Staff', email: 'staff@vendor.example.com', password: 'Str0ng!Pass', password_confirmation: 'Str0ng!Pass', is_active: '1', is_owner: '0', profile: { preferred_locale: 'en', bio: '', preferences: {}, additional_information: {}, date_of_birth: '1990-01-01', gender: '1', nationality: 'Egyptian', national_id: '' }, address: { type: '3', label: 'HQ', phone: '+1234567890', address: '12 Nile St, Cairo', latitude: 30.0444, longitude: 31.2357, city_id: '1', state_id: '1', country_id: '1', postal_code: '11511' } } })),
      item('Update Vendor Admin', req('PUT', 'vendor-admins/:id', { v: { id: '1' }, body: { vendor_id: '1', role_id: '1', name: 'Vendor Staff', email: 'staff@vendor.example.com', password: '', password_confirmation: '', is_active: '1', is_owner: '0', profile: { preferred_locale: 'en', bio: '', date_of_birth: '1990-01-01', gender: '2', nationality: '', national_id: '' }, address: { type: '3', label: 'HQ', phone: '+1234567890', address: '12 Nile St, Cairo', city_id: '1', country_id: '1' } } })),
      item('Delete Vendor Admin', req('DELETE', 'vendor-admins/:id', { v: { id: '1' } })),
      item('Toggle Vendor Admin Active', req('PUT', 'vendor-admins/:id/toggle-is-active', { v: { id: '1' } })),
      item('Restore Vendor Admin Account', req('POST', 'vendor-admins/:id/restore-account', { v: { id: '1' } })),
      item('Export Vendor Admins', req('POST', 'vendor-admins/export', { query: [['search', '', true], ['vendorId', '', true], ['roleId', '', true], ['isActive', '', true], ['isOwner', '', true]] })),
      item('Import Vendor Admins', req('POST', 'vendor-admins/import', { formdata: [...importFile, { key: 'chunk_size', value: '500', type: 'text' }, { key: 'override', value: 'true', type: 'text' }] })),
      item('Validate Import Vendor Admins', req('POST', 'vendor-admins/import/validate', { formdata: [...importFile, { key: 'chunk_size', value: '500', type: 'text' }, { key: 'override', value: 'true', type: 'text' }] }))
    ], [
      'Platform management of vendor staff accounts (Modules/VendorAdmin) — the admin is cross-vendor',
      'by design, so vendor_id is taken from the request body on writes here (unlike the vendor portal,',
      'which resolves it from the JWT). Guard admin-api; permissions vendor-admins.{show,create,update,',
      'destroy,export,import} (restore-account + toggle-is-active ride the update key).',
      '',
      'StoreVendorAdminRequest/UpdateVendorAdminRequest: vendor_id (required, exists) — role_id must',
      'belong to the SAME vendor (TENANCY-002); name min 3; email unique on vendor_admins; password',
      'strong regex (min 8, upper/lower/digit/symbol) + password_confirmation (required on store,',
      'optional on update); is_active/is_owner tinyInteger 0/1. Nested profile.* (gender int:',
      '1=Male, 2=Female) and address.* (type: 1=Home, 2=Work, 3=Office, 4=Other; address.address is',
      'required whenever an address object is sent). No username/birth_date/blocked columns exist.',
      '',
      'List filters map to VendorAdminFilter: search (name/email/vendor name), vendorId, roleId,',
      'isActive, isOwner (+per_page, default 10). Export (POST) accepts the same filters. Import is',
      'multipart: file (xlsx/xls/csv, max 10MB) + chunk_size (10-1000, default 500) + override',
      "('true'/'false', default true) — the import pipeline enforces the same password policy."
    ].join('\n')),
    folder('Vendor Roles & Permissions', [
      item('List Vendor Roles', req('GET', 'vendor-roles', { query: [['search', '', true], ['permissionType', '', true], ['vendorId', '', true], ['per_page', '10', true]] })),
      item('All Vendor Roles (no pagination)', req('GET', 'vendor-roles/all', { query: [['search', '', true], ['permissionType', '', true], ['vendorId', '', true]] })),
      item('Get Vendor Role', req('GET', 'vendor-roles/:id', { v: { id: '1' } })),
      item('Create Vendor Role', req('POST', 'vendor-roles', { body: { vendor_id: '1', 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Manages catalog CRUD for this vendor', 'ar.description': 'يدير عمليات الكتالوج لهذا المورد', permission_type: 'custom', permissions: ['vendor-staff.show'] } })),
      item('Update Vendor Role', req('PUT', 'vendor-roles/:id', { v: { id: '1' }, body: { 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Updated description', 'ar.description': '', permission_type: 'custom', permissions: ['vendor-staff.show'] } })),
      item('Delete Vendor Role', req('DELETE', 'vendor-roles/:id', { v: { id: '1' } })),
      item('List Vendor Permissions', req('GET', 'vendor-permissions'))
    ], [
      'Cross-vendor role definitions for the vendor portal ACL (Modules/VendorAdmin). VendorRole is',
      'Astrotomic-translatable (mirrors TenantRole): name + description live in vendor_role_translations',
      '(en/ar). Responses expose localized name/description plus translations when eager-loaded.',
      'permission_type + permissions JSON still define the grant. Guard admin-api; permissions',
      'vendor-roles.{show,create,update,destroy}; GET vendor-permissions is auth-only (no permission',
      'key) and returns the flattened vendor ACL catalog the permissions array is validated against.',
      '',
      'StoreVendorRoleRequest: vendor_id (required — platform admin creates a role for a specific',
      "vendor, REQ-031-002), {locale}.name required per supported locale (en, ar) and unique per",
      'vendor+locale, {locale}.description nullable (3..5000), permission_type all|custom (stored as',
      'int: 1=all, 2=custom), permissions required when custom and every entry must be a key from',
      'VendorAclPermissionKeys (e.g. vendor-staff.show). Update takes translations +',
      'permission_type/permissions — the role stays on its vendor. Index/all filters: search',
      '(translated name/description), permissionType, vendorId.'
    ].join('\n')),
    folder('Tenant-Vendors', [
      item('List Tenant-Vendors', req('GET', 'tenant-vendors', { query: [['search', '', true], ['status', '', true], ['tenantId', '', true], ['vendorId', '', true]] })),
      item('Onboard Vendor onto Tenant', req('POST', 'tenant-vendors', { body: { tenant_id: '1', vendor_id: '1', commission_percentage: '0', notes: '' } })),
      item('Get Tenant-Vendor', req('GET', 'tenant-vendors/:id', { v: { id: '1' } })),
      item('Approve Vendor', req('POST', 'tenant-vendors/:id/approve', { v: { id: '1' }, body: { status: '2', notes: '' } })),
      item('Suspend Vendor', req('POST', 'tenant-vendors/:id/suspend', { v: { id: '1' }, body: { status: '3', notes: '' } })),
      item('Reject Vendor', req('POST', 'tenant-vendors/:id/reject', { v: { id: '1' }, body: { status: '4', notes: '' } })),
      item('Reset to Pending', req('POST', 'tenant-vendors/:id/pending', { v: { id: '1' }, body: { status: '1', notes: '' } })),
      item('Update Commission', req('POST', 'tenant-vendors/:id/commission', { v: { id: '1' }, body: { commission_percentage: '10.00' } }))
    ], 'status is an int enum: 1=pending, 2=approved, 3=suspended, 4=rejected. Transitions are state-machine-guarded (422 invalid-transition). Onboarding defaults to pending; duplicate (tenant_id, vendor_id) → 422.'),
    folder('Vendor Documents', [
      item('List Vendor Documents', req('GET', 'vendor-documents', { query: [['search', '', true], ['vendorId', '', true], ['type', '', true], ['status', '', true]] })),
      item('Upload Vendor Document', req('POST', 'vendor-documents', { formdata: [{ key: 'vendor_id', value: '1', type: 'text' }, { key: 'type', value: 'trade_license', type: 'text' }, { key: 'status', value: 'pending', type: 'text' }, ...docFile] })),
      item('Get Vendor Document', req('GET', 'vendor-documents/:id', { v: { id: '1' } })),
      item('Update Vendor Document', req('PUT', 'vendor-documents/:id', { v: { id: '1' }, body: { type: 'tax_certificate', status: 'approved' } })),
      item('Delete Vendor Document', req('DELETE', 'vendor-documents/:id', { v: { id: '1' } })),
      item('Approve Vendor Document', req('POST', 'vendor-documents/:id/approve', { v: { id: '1' }, body: { status: 'approved' } })),
      item('Reject Vendor Document', req('POST', 'vendor-documents/:id/reject', { v: { id: '1' }, body: { status: 'rejected' } }))
    ], 'StoreVendorDocumentRequest: vendor_id, type (VendorDocumentType enum: trade_license|tax_certificate|bank_statement|identity_document|other), path (file: pdf/jpg/jpeg/png/webp, max 15MB), status? (pending|approved|rejected). File upload handled in service.'),
    folder('Vendor Payout Accounts', [
      item('List Vendor Payout Accounts', req('GET', 'vendor-payout-accounts', { query: [['search', '', true], ['vendorId', '', true], ['tenantId', '', true], ['provider', '', true], ['isVerified', '', true]] })),
      item('Create Vendor Payout Account', req('POST', 'vendor-payout-accounts', { body: { vendor_id: '1', tenant_id: '1', provider: 'stripe_connect', external_account_reference: 'acct_12345', is_verified: '0' } })),
      item('Get Vendor Payout Account', req('GET', 'vendor-payout-accounts/:id', { v: { id: '1' } })),
      item('Update Vendor Payout Account', req('PUT', 'vendor-payout-accounts/:id', { v: { id: '1' }, body: { provider: 'bank_transfer', external_account_reference: 'GB29NWBK60161331926819', is_verified: '1' } })),
      item('Delete Vendor Payout Account', req('DELETE', 'vendor-payout-accounts/:id', { v: { id: '1' } })),
      item('Verify Payout Account', req('POST', 'vendor-payout-accounts/:id/verify', { v: { id: '1' } })),
      item('Unverify Payout Account', req('POST', 'vendor-payout-accounts/:id/unverify', { v: { id: '1' } }))
    ], 'StoreVendorPayoutAccountRequest: vendor_id, tenant_id, provider, external_account_reference, is_verified?. UNIQUE(vendor_id, tenant_id) → 422 duplicate-account (incl. race). external_account_reference masked in lists, full on single show.'),
    folder('Vendor Addresses', [
      item('List Vendor Addresses', req('GET', 'vendor-addresses', { query: [['search', '', true], ['vendorId', '', true], ['tenantId', '', true], ['type', '', true], ['countryId', '', true]] })),
      item('Create Vendor Address', req('POST', 'vendor-addresses', { body: { vendor_id: '1', tenant_id: '1', type: '3', country_id: '1', state_id: '1', city_id: '1', line1: '', line2: '', postal_code: '', phone: '' } })),
      item('Update Vendor Address', req('PUT', 'vendor-addresses/:id', { v: { id: '1' }, body: { vendor_id: '1', tenant_id: '1', type: '3', line1: '', postal_code: '' } })),
      item('Delete Vendor Address', req('DELETE', 'vendor-addresses/:id', { v: { id: '1' } })),
      item('Get Vendor Address', req('GET', 'vendor-addresses/:id', { v: { id: '1' } }))
    ], 'StoreVendorAddressRequest: vendor_id, tenant_id?, type (VendorAddressType int: 1=legal|2=warehouse|3=office|4=returns), area refs, address lines, phone.'),
    folder('Presigned Upload', [
      item('Generate Presigned Upload (single)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', file_name: 'avatar.png', file_type: 'image/png' } })),
      item('Generate Presigned Upload (batch)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', files: [{ file_name: 'a.png', file_type: 'image/png' }, { file_name: 'b.jpg', file_type: 'image/jpeg' }] } }))
    ], [
      'Mints presigned S3 PUT URLs. Guard auth:admin-api AND permission:uploads.generate (REQ-022-005)',
      '— a caller without the grant gets the standard ApiResponseTrait 403 shape.',
      '',
      'upload_group_uuid: required, must be a valid UUID (groups the files of one logical upload).',
      'model: required, must be one of ModelRegistry::getSupportedModels() — Admin, User, Tenant,',
      'TenantAdmin, TenantOwner, SupportTicket, CoreConfig. An unsupported model returns 400.',
      'file_name/file_type are required_without:files; files[] is required_without:file_name',
      '(max PresignedUploadConstants::MAX_BATCH_SIZE). file_type must be an allowed image MIME type.',
      '',
      'Response: upload_url, s3_key, expires_at, file_name, file_type (single) or',
      '{files[], expires_at, count} (batch). A batch shares ONE expiry across every URL, and',
      'expires_at is exactly the deadline the URL is signed for. PUT the raw bytes to upload_url',
      'with the same Content-Type, then persist the returned s3_key on your entity.'
    ].join('\n')),
    folder('Platform Settings', [
      item('List Platform Settings', req('GET', 'settings/platform', { description: DESC_LIST_PLATFORM_SETTINGS })),
      item('Update Platform Settings', req('PUT', 'settings/platform', { body: { default_currency_id: 1, default_return_window_days: 14, default_allow_guest_checkout: true }, description: DESC_UPDATE_PLATFORM_SETTINGS }))
    ], [
      'Typed platform-wide registry (Modules/Settings, REQ-032-001). The set of valid keys lives in',
      'Modules/Settings/config/settings_registry.php — an UNREGISTERED key is rejected 422, not',
      'silently dropped (which is how Core\'s /configs endpoint used to behave).',
      '',
      'Keys: default_currency_id, default_allow_guest_checkout,',
      'default_vendor_marketplace_enabled, default_return_window_days,',
      'default_vendor_product_auto_publish, payment_providers_enabled,',
      'payment_provider_shared_secret, max_vendors_per_tenant, max_products_per_vendor,',
      'default_commission_percentage.',
      '',
      'There is no default_timezone / default_tax_rate: both tenant columns are DERIVED (from the',
      'tenant\'s shipping-origin country and its active tax row), so a provisioning default would be',
      'overwritten by the first observer run.',
      '',
      'The default_* keys are the values a NEW tenant\'s settings row is seeded from (REQ-032-003).',
      'Booleans accept true/false or 1/0 and are always stored as 1/0.',
      'payment_provider_shared_secret is encrypted at rest and returned MASKED (********) on every',
      'surface including this one — you can write it, you can never read it back.',
      '',
      'This registry is separate from Core\'s /configs (core_configs): Core stays the public-read',
      'layer for logo/contacts/terms/mobile/maintenance_mode; Settings owns these keys. Do not add',
      'a key here that Core already owns.',
      '',
      'Permissions: settings.platform.show / settings.platform.manage.'
    ].join('\n')),
    folder('Tenant Settings', [
      item('Get Tenant Settings', req('GET', 'settings/tenants/:id', { v: { id: '1' } })),
      item('Update Tenant Settings', req('PUT', 'settings/tenants/:id', { v: { id: '1' }, body: { currency_id: 1, shipping_origin_country_id: 65, shipping_origin_state_id: 3236, shipping_origin_city_id: 42085, return_window_days: 30, allow_guest_checkout: false, vendor_marketplace_enabled: true, vendor_product_auto_publish: false }, description: DESC_UPDATE_TENANT_SETTINGS })),
      item('Export Tenant Settings', req('GET', 'settings/tenants/:id/export', { v: { id: '1' } })),
      item('Import Tenant Settings (inline payload)', req('POST', 'settings/tenants/:id/import', { v: { id: '2' }, body: { version: 1, settings: { return_window_days: 30, allow_guest_checkout: false } } })),
      item('Import Tenant Settings (clone another tenant)', req('POST', 'settings/tenants/:id/import', { v: { id: '2' }, body: { source_tenant_id: 1 } }))
    ], [
      'Any tenant\'s settings, addressed by the route {id} (REQ-032-002). This is the ONE surface',
      'where a tenant id is not resolved from the acting principal — a platform admin is cross-tenant',
      'by design and has no tenant of their own. A tenant with no settings row returns 404.',
      '',
      'Writable keys (admin may write ALL of them): currency_id, shipping_origin_country_id,',
      'shipping_origin_state_id, shipping_origin_city_id, allow_guest_checkout,',
      'vendor_marketplace_enabled, return_window_days, and the admin-only vendor_product_auto_publish',
      '(a TENANT admin gets 422 on that one).',
      '',
      'READ-ONLY (derived; 422 "unknown key" if you try to write them, present in every GET):',
      'timezone follows countries.timezone of shipping_origin_country_id; tax_rate mirrors the',
      'tenant\'s active taxes.rate.',
      '',
      'SHIPPING ORIGIN is validated as a UNIT: send all three of shipping_origin_country_id /',
      '_state_id / _city_id together or none of them. The state must belong to the country and the',
      'city must belong to the state and the country, else 422. Send all three as null to clear.',
      '',
      'EXPORT/IMPORT (REQ-032-009) — tenant onboarding. Export returns',
      '{version, exported_at, source_tenant_id, settings} built from the REGISTRY, not the row, so it',
      'carries no id/tenant_id/audit/file columns and is safe to replay against another tenant. The',
      'export response\'s `settings` block is exactly the import body\'s `settings` block — an export',
      'round-trips verbatim.',
      '',
      'Import takes EITHER `settings` (inline) OR `source_tenant_id` (clone a template tenant), never',
      'both (422). Every key is validated exactly as a direct PUT would validate it, so an import can',
      'never smuggle in a value a PUT would refuse. A `version` newer than the supported one is',
      'rejected 422 rather than partially applied. Import is Admin-only: it writes keys the',
      'tenant_writable whitelist forbids a tenant admin from setting individually.',
      '',
      'Permissions: settings.tenant.show / .manage / .export / .import.'
    ].join('\n')),
    folder('Gift Cards', [
      item('Gift Card Overview', req('GET', 'gift-card-overview')),
      item('Reconciliation Exceptions', req('GET', 'gift-card-reconciliation')),
      item('Security Alerts', req('GET', 'gift-card-security-alerts'))
    ], 'Platform-wide aggregate and masked oversight; no bearer-code access.'),
    folder('Inbound Webhook Receivers (platform)', [
      item('Payment Gateway Webhook', {
        method: 'POST',
        header: [JSON_HDR, CT_HDR],
        body: { mode: 'raw', raw: '{\n  "type": "transaction.captured",\n  "obj": { "id": "txn_123", "amount_cents": 10000, "success": true }\n}', options: { raw: { language: 'json' } } },
        url: { raw: '{{baseUrl}}/api/webhooks/payments/:provider', host: ['{{baseUrl}}'], path: ['api', 'webhooks', 'payments', ':provider'], variable: [{ key: 'provider', value: 'paymob' }] }
      }),
      item('Shipping Carrier Webhook', {
        method: 'POST',
        header: [JSON_HDR, CT_HDR],
        body: { mode: 'raw', raw: '{\n  "event": "shipment.status_changed",\n  "tracking_number": "SPX-123456",\n  "status": "in_transit"\n}', options: { raw: { language: 'json' } } },
        url: { raw: '{{baseUrl}}/api/webhooks/shipping-providers/:provider', host: ['{{baseUrl}}'], path: ['api', 'webhooks', 'shipping-providers', ':provider'], variable: [{ key: 'provider', value: 'aramco' }] }
      })
    ], [
      'UNAUTHENTICATED inbound receivers (Modules/Payment/routes/webhook.php and',
      'Modules/ShippingProvider/routes/webhook.php) — the driver-verified HMAC signature is the',
      'trust boundary, NOT a JWT, so these do NOT use the collection bearer token. The platform',
      'calls them; they are documented here for ops/debugging and firewall configuration.',
      '',
      '{provider} is the provider `code` that resolves the driver through its named container',
      'binding (payment-gateway.{code} / carrier.{code}). Payment providers match [a-z0-9_]+ and',
      'are rate-limited (throttle:500,1) because signature verification costs a DB read per call;',
      'shipping carriers match [a-z0-9-]+. Body shape is gateway-specific — the example is',
      'illustrative only. Only ONLINE gateways receive webhooks (manual gateways like COD/bank',
      'transfer are confirmed via the authenticated tenant payments approve/reject endpoints).'
    ].join('\n')),
    folder('Feature Flags', [
      item('List Feature Flags', req('GET', 'settings/feature-flags')),
      item('Flip Flag (platform-wide)', req('PUT', 'settings/feature-flags/:key', { v: { key: 'vendor_self_onboarding' }, body: { is_enabled: true } })),
      item('Flip Flag (single tenant override)', req('PUT', 'settings/feature-flags/:key', { v: { key: 'vendor_self_onboarding' }, body: { is_enabled: true, tenant_id: 1 } }))
    ], [
      'Boolean feature flags (REQ-032-005). Registered keys: vendor_self_onboarding, guest_wishlist,',
      'product_reviews, loyalty_program — an unregistered key is 422, and evaluates as OFF internally',
      '(a typo must never enable a gated feature).',
      '',
      'Evaluation order in FeatureFlagService::isEnabled(key, tenantId): tenant override row →',
      'platform-wide row (tenant_id NULL) → the registry default. Omit tenant_id in the body to set',
      'the platform-wide default; include it to set one tenant\'s override.',
      '',
      'Exactly one platform-wide row can exist per key. The unique(tenant_id, key) index cannot',
      'enforce that (SQL treats NULLs as distinct), so the repository does.',
      '',
      'Boolean only in v1 — no percentage rollouts. Admin-only surface: flags are a platform rollout',
      'control, not something a tenant flips for itself.',
      '',
      'Permissions: settings.feature-flags.show / settings.feature-flags.manage.'
    ].join('\n'))
  ]
};

const out = JSON.stringify(collection, null, 2);
fs.writeFileSync(path.join(__dirname, 'Admin APIs.postman_collection.json'), out + '\n');
console.log('Admin collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
