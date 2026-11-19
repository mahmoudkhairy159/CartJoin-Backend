// Generates Tenant-APIs.postman_collection.json from actual routes (tenant-api guard)
// Run: node documentation/postman/_build_tenant.cjs
const fs = require('fs');
const path = require('path');
const productReview = require('./_product_review.cjs');
const packing = require('./_packing.cjs');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{tenantUrl}}/${segs.join('/')}`, host: ['{{tenantUrl}}'], path: segs };
  if (opts.query) out.query = opts.query.map(([k, v, d]) => ({ key: k, value: v, disabled: !!d }));
  if (opts.v) out.variable = Object.entries(opts.v).map(([k, val]) => ({ key: k, value: val }));
  return out;
}
function req(method, p, { body, query, v, formdata, headers, description } = {}) {
  const header = [JSON_HDR, ...(headers || [])];
  let bodyObj;
  if (formdata) bodyObj = { mode: 'formdata', formdata };
  else if (body !== undefined) {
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

// Registry-backed settings endpoints — see _build_admin.cjs for the shared
// Core `core_config` / Settings `settings_registry` primitives these describe.
const DESC_GET_CONFIGS = 'Core config read for the tenant surface — `general` + `contacts` + `mobile` sections only. Each entry is trimmed to `{type, value, display_name}` (`validation`, `section` and `key` are stripped; the map is still keyed by config key).\n\nSame numeric casting as the admin surface: `boolean` -> `0`/`1`, `number` -> float.';

const DESC_UPDATE_MY_SETTINGS = 'Tenant Admin surface: writes the acting tenant’s own row. The tenant id is resolved from the JWT — there is no `{id}` segment and a `tenant_id` in the body is stripped.\n\n- Only keys flagged `tenant_writable` in `settings_registry.tenant` may be written. A registered-but-admin-only key (`vendor_product_auto_publish`) is **422** (`... can only be changed by a platform administrator.`), not a silent drop.\n- Unknown key -> 422; empty body -> 422.\n- The `shipping_origin_*` trio is validated as a unit (see the Admin equivalent).\n- Booleans accept `true`/`false`, `1`/`0` or `"1"`/`"0"`.\n- Success is message-only: no `data` payload.';
const item = (name, r) => ({ name, request: r });
const folder = (name, items, description) => ({ name, item: items, ...(description ? { description } : {}) });
const importFile = [{ key: 'file', type: 'file', src: [] }];

const collection = {
  info: {
    name: 'Tenant APIs',
    description: [
      'Guard: tenant-api  |  Base URL: {{tenantUrl}}/v1  (resolves to /api/tenant/v1/...)',
      '',
      'Actor: tenant-admin (staff of a single tenant). Sources: Modules/Auth, Modules/Tenant',
      '(self-service store profile + branches + dealer-platform), Modules/TenantAdmin',
      '(roles/staff), Modules/User (tenant users), Modules/Core (dashboard/config/etc),',
      'Modules/Area (read), Modules/Currency (read), Modules/Notification,',
      'Modules/SupportTicket (tenant-scoped),',
      'Modules/Faqs (tenant-scoped FAQ content),',
      'Modules/Tax (tenant-scoped tax rates),',
      'Modules/Brand (tenant-scoped product brands),',
      'Modules/Category (tenant-scoped, self-referencing product categories),',
      'Modules/Product (tenant catalog: products, variants, images, attributes,',
      'attribute groups, attribute values),',
      'Modules/FlashSale (tenant flash sales + nested flash-sale products),',
      'Modules/Banner (tenant-scoped storefront banners),',
      'Modules/Inventory (locations, balances, adjustments, movements),',
      'Modules/Settings (own-tenant typed settings + export).',
      '',
      'Auth: bearer token via {{tenantToken}}.',
      '',
      'Field notes: login uses `identity` (email or username); reset/verify use `code`;',
      'change-password uses `old_password` + `password`/`password_confirmation`. tenant_id is',
      'auto-merged from the authenticated tenant context (never sent by client).',
      '',
      'Commerce back-office on this surface: Order (status/cancel/notes/export), Payment',
      '(gateways + approve/reject), Refund, OrderReturn (RMA), Coupon, Promotion, PriceList +',
      'UserGroups, Pricing (product-prices), Commission (rules/adjustments/capture), Wallet,',
      'Loyalty, GiftCard, Webhook, Shipping (zones/methods/rates/shipments), ShippingProvider',
      '(enable/credentials/labels/rate quotes), SettlementPayout (settlements/payouts/settings),',
      'Review + product Questions, Cms, Seo, Storefront, RecommendationEngine, Reports,',
      'AuditLog, Search (query log), Dashboard widgets.'
    ].join('\n'),
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
  },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{tenantToken}}', type: 'string' }] },
  item: [
    folder('Auth', [
      item('Login', req('POST', 'auth/login', { body: { identity: '{{tenantEmail}}', password: '{{tenantPassword}}' } })),
      item('Logout', req('POST', 'auth/logout')),
      item('Refresh Token', req('POST', 'auth/refresh-token')),
      item('Get Info', req('GET', 'auth/get-info')),
      item('Update Info', req('POST', 'auth/update-info', { body: { name: '', username: '', email: '', phone: '+1234567890', birth_date: '' } })),
      item('Update FCM Token', req('POST', 'auth/update-fcm-token', { body: { token: '', device_id: '' } })),
      item('Delete Account', req('DELETE', 'auth/account')),
      item('Change Password', req('POST', 'change-password', { body: { old_password: '', password: '', password_confirmation: '' } })),
      item('Forgot Password', req('POST', 'forgot-password', { body: { email: '{{tenantEmail}}' } })),
      item('Resend OTP Code', req('POST', 'resend-otp-code', { body: { email: '{{tenantEmail}}' } })),
      item('Verify OTP Code', req('POST', 'verify-otp-code', { body: { email: '{{tenantEmail}}', code: '' } })),
      item('Reset Password', req('POST', 'reset-password', { body: { email: '{{tenantEmail}}', code: '', password: '', password_confirmation: '' } }))
    ]),
    folder('My Store (self-service)', [
      item('Get My Store', req('GET', 'me')),
      item('Update My Store', req('PUT', 'me', { body: { 'en.name': '', email: '', phone: '+1234567890' } })),
      item('Update Working Hours', req('POST', 'me/update-working-hours', { body: { working_days: [{ day: '1', is_open: '1', slots: [{ from: '09:00', to: '17:00' }] }] } })),
      item('Update Owners', req('POST', 'me/update-owners', { body: { owner_ids: [1] } }))
    ], 'UpdateTenantRequest: {locale}.name, email, phone (+), image (multipart when uploading).'),
    folder('Tenant Branches', [
      item('List Tenant Branches', req('GET', 'tenant-branches', { query: [['search', '', true]] })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Create Branch', req('POST', 'tenant-branches', { body: { en: { name: '' }, ar: { name: '' }, tenant_id: '1', address: { en: { address: '' }, ar: { address: '' }, type: 1, phone: '', latitude: 0, longitude: 0, city_id: null, state_id: null, country_id: null, postal_code: '' }, phone: '', email: '' } })),
      item('Update Branch', req('PUT', 'tenant-branches/:id', { v: { id: '1' }, body: { en: { name: '' }, ar: { name: '' }, address: { en: { address: '' }, ar: { address: '' }, type: 1, phone: '', latitude: 0, longitude: 0, city_id: null, state_id: null, country_id: null, postal_code: '' }, phone: '', email: '' } })),
      item('Delete Branch', req('DELETE', 'tenant-branches/:id', { v: { id: '1' } }))
    ], 'StoreTenantBranchRequest: {locale}.name (unique per tenant), tenant_id (create only — immutable afterwards, and not accepted by UpdateTenantBranchRequest), address{ {locale}.address (required, max 5000), type (nullable, BranchAddressType 1–4), phone, latitude (-90..90), longitude (-180..180), city_id, state_id, country_id, postal_code }, phone (+digits, 10-15), email. BranchAddress.address is TRANSLATABLE (branch_address_translations) — nested per locale under `address`. The former `label` field was removed. Responses include current-locale `address`, locale-keyed `address.translations`, and when loaded nested `city`/`state`/`country`. Branch `translations` is a locale-keyed map ({"en":{"name":…,"slug":…}}), NOT a list. Branches have no is_active state and no toggle-is-active route.'),
    folder('Tenant Admins (staff)', [
      item('List Tenant Admins', req('GET', 'tenant-admins', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Get Tenant Admin', req('GET', 'tenant-admins/:id', { v: { id: '1' } })),
      item('Create Tenant Admin', req('POST', 'tenant-admins', { body: { tenant_id: '1', role_id: '1', name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Update Tenant Admin', req('PUT', 'tenant-admins/:id', { v: { id: '1' }, body: { role_id: '1', name: '', email: '', phone: '', is_active: '1', blocked: '0' } })),
      item('Delete Tenant Admin', req('DELETE', 'tenant-admins/:id', { v: { id: '1' } })),
      item('Deactivate Tenant Admin', req('POST', 'tenant-admins/:id/deactivate', { v: { id: '1' } })),
      item('Export Tenant Admins', req('POST', 'tenant-admins/export')),
      item('Import Tenant Admins', req('POST', 'tenant-admins/import', { formdata: importFile })),
      item('Validate Import Tenant Admins', req('POST', 'tenant-admins/import/validate', { formdata: importFile }))
    ]),
    folder('Tenant Roles & Permissions', [
      item('List Permissions', req('GET', 'permissions')),
      item('List Tenant Roles', req('GET', 'tenant-roles', { query: [['search', '', true]] })),
      item('Tenant Roles Dropdown', req('GET', 'tenant-roles/list-dropdown', { query: [['search', '', true]] })),
      item('All Tenant Roles (no pagination)', req('GET', 'tenant-roles/all', { query: [['search', '', true]] })),
      item('Get Tenant Role', req('GET', 'tenant-roles/:id', { v: { id: '1' } })),
      item('Create Tenant Role', req('POST', 'tenant-roles', { body: { 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Manages catalog CRUD for this tenant', 'ar.description': '', permission_type: 'custom', permissions: ['catalog.products.show', 'catalog.products.create', 'catalog.products.update'] } })),
      item('Update Tenant Role', req('PUT', 'tenant-roles/:id', { v: { id: '1' }, body: { 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Manages catalog CRUD for this tenant', 'ar.description': '', permission_type: 'custom', permissions: ['catalog.products.show', 'catalog.products.update'] } })),
      item('Delete Tenant Role', req('DELETE', 'tenant-roles/:id', { v: { id: '1' } }))
    ], 'GAP-001 additions (Modules/TenantAdmin): tenant owners/admins create and manage their own roles. Guard auth:tenant-api; permissions tenant-roles.{show,create,update,destroy}. {locale}.name required per locale (en, ar) and unique per locale; {locale}.description nullable (3..5000 chars). permission_type: all | custom; permissions[] is required when custom, every key must exist in the merged tenant ACL catalog, and the grant-ceiling policy refuses with 403 if the acting admin grants a permission it does not itself hold. Delete returns 400 when the role is still assigned to tenant admins. tenant_id is never accepted from the body. Cross-tenant resource access returns 404, not 403.'),
    folder('Users (tenant-scoped)', [
      item('List Users', req('GET', 'users', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Users Dropdown', req('GET', 'users/list-dropdown', { query: [['search', '', true]] })),
      item('Tenant Users', req('GET', 'users/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get User', req('GET', 'users/:id', { v: { id: '1' } })),
      item('Create User', req('POST', 'users', { body: { name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Update User', req('PUT', 'users/:id', { v: { id: '1' }, body: { name: '', email: '', phone: '', is_active: '1', blocked: '0' } })),
      item('Delete User', req('DELETE', 'users/:id', { v: { id: '1' } })),
      item('Toggle User Active', req('POST', 'users/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Users', req('POST', 'users/export')),
      item('Import Users', req('POST', 'users/import', { formdata: importFile })),
      item('Validate Import Users', req('POST', 'users/import/validate', { formdata: importFile }))
    ], 'tenant_id is injected from the authenticated tenant context; do NOT send it in the body.'),
    folder('Core', [
      item('Get Configs', req('GET', 'configs', { description: DESC_GET_CONFIGS })),
      item('Web Configs', req('GET', 'configs/web')),
      item('Mobile Configs', req('GET', 'configs/mobile')),
      item('Terms', req('GET', 'configs/terms')),
      item('Client Terms', req('GET', 'configs/client-terms')),
      item('List Colors', req('GET', 'colors', { query: [['search', '', true]] })),
      item('List Tags', req('GET', 'tags', { query: [['search', '', true]] })),
      item('List Import Templates', req('GET', 'import-templates')),
      item('Download Import Template', req('GET', 'import-templates/:key', { v: { key: 'users' } })),
      item('Generate Presigned Upload (single)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', file_name: 'photo.png', file_type: 'image/png' } })),
      item('Generate Presigned Upload (batch)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', files: [{ file_name: 'a.png', file_type: 'image/png' }, { file_name: 'b.jpg', file_type: 'image/jpeg' }] } }))
    ], [
      'Core is platform-wide reference data — Colors, Tags and CoreConfig are NOT tenant-scoped,',
      'so these reads return the same platform set every surface sees (no tenant filtering).',
      'Reads are unauthenticated storefront routes; the upload route is guarded.',
      '',
      'Configs: index returns general + contacts + mobile sections; /web returns general + contacts;',
      '/mobile adds the mobile section; /terms and /client-terms return the localized',
      'privacy_policy / terms_of_services / cancellation_policy trio for the current locale.',
      '',
      'Colors: read-only list (translatable title per locale + code swatch). Tags: read-only list.',
      'Import templates: GET / lists available keys; GET /{key} streams the xlsx',
      '(tenant keys: users, tenant-admins).',
      '',
      'Presigned Upload: auth:tenant-api AND tenantPermission:uploads.generate (REQ-022-005).',
      'upload_group_uuid must be a valid UUID; model must be in ModelRegistry::getSupportedModels().',
      'Single via file_name/file_type, batch via files[] — a batch shares ONE expiry across every URL,',
      'and expires_at is exactly the deadline the URL is signed for. PUT the bytes to upload_url with',
      'the same Content-Type, then persist the returned s3_key.'
    ].join('\n')),
    folder('Geo / Areas (read)', [
      item('List Countries', req('GET', 'area/countries', { query: [['search', '', true], ['currencyId', '', true], ['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['search', '', true], ['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['search', '', true], ['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } }))
    ], 'Platform-wide geography reference data — global, NOT tenant-scoped, so the usual cross-tenant 404 rule does not apply. Read-only: the tenant surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record (enforced explicitly, because the tenant guard bypasses App\\Scopes\\ActiveScope). Countries eager-load currency and nest it on the resource (no currency_id on this surface). Optional filters: ?currencyId on countries, ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic. config/tenant_acl.php registers {countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:tenant-api is the only gate.'),
    folder('Currencies (read-only)', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true]] })),
      item('Currencies Dropdown', req('GET', 'currencies/list-dropdown', { query: [['search', '', true]] })),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } }))
    ], 'Platform-level ISO 4217 reference data (global, not tenant-scoped). Read-only here; tenants browse ACTIVE currencies to pick their store currency via tenant_settings.currency_id. Non-admin surfaces force isActive=1.'),
    folder('Tenant-Vendors (marketplace association)', [
      item('List Tenant-Vendors', req('GET', 'tenant-vendors', { query: [['search', '', true], ['status', '', true], ['vendorId', '', true]] })),
      item('Get Tenant-Vendor', req('GET', 'tenant-vendors/:id', { v: { id: '1' } })),
      item('Approve Vendor', req('POST', 'tenant-vendors/:id/approve', { v: { id: '1' }, body: { status: '2', notes: '' } })),
      item('Suspend Vendor', req('POST', 'tenant-vendors/:id/suspend', { v: { id: '1' }, body: { status: '3', notes: '' } })),
      item('Reject Vendor', req('POST', 'tenant-vendors/:id/reject', { v: { id: '1' }, body: { status: '4', notes: '' } })),
      item('Reset to Pending', req('POST', 'tenant-vendors/:id/pending', { v: { id: '1' }, body: { status: '1', notes: '' } })),
      item('Update Commission', req('POST', 'tenant-vendors/:id/commission', { v: { id: '1' }, body: { commission_percentage: '10.00' } }))
    ], 'Force-scoped to the authenticated tenant (404 on cross-tenant). status int enum: 1=pending, 2=approved, 3=suspended, 4=rejected; state-machine-guarded (422 invalid-transition). No tenant store — onboarding is admin-owned.'),
    folder('Vendor Addresses (read-only)', [
      item('List Vendor Addresses', req('GET', 'vendor-addresses', { query: [['search', '', true], ['vendorId', '', true], ['type', '', true], ['countryId', '', true]] })),
      item('Get Vendor Address', req('GET', 'vendor-addresses/:id', { v: { id: '1' } }))
    ], 'Tenant-scoped read-only. An address is visible if its tenant_id matches OR its vendor is approved on the tenant via tenant_vendors.'),
    folder('Vendor Payout Accounts (read-only)', [
      item('List Vendor Payout Accounts', req('GET', 'vendor-payout-accounts', { query: [['search', '', true], ['vendorId', '', true], ['provider', '', true], ['isVerified', '', true]] })),
      item('Get Vendor Payout Account', req('GET', 'vendor-payout-accounts/:id', { v: { id: '1' } }))
    ], 'Tenant-scoped read-only (404 on cross-tenant). external_account_reference is ALWAYS masked on the tenant surface (settlement reference only).'),
    folder('Notifications', [
      item('List Notifications', req('GET', 'notifications', { query: [['read', '', true], ['channel', '', true], ['status', '', true], ['search', '', true], ['per_page', '15', false]] })),
      item('Get Notification', req('GET', 'notifications/:id', { v: { id: '1' } })),
      item('Mark as Read', req('POST', 'notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('Mark All as Read', req('POST', 'notifications/mark-all-as-read')),
      item('List Topics', req('GET', 'notifications/topics', { query: [['type', '', true], ['search', '', true]] })),
      item('List Subscriptions', req('GET', 'notifications/subscriptions')),
      item('Subscribe to Topic', req('POST', 'notifications/topics/subscribe', { body: { topic_key: '', channels: ['database'] } })),
      item('Unsubscribe from Topic', req('POST', 'notifications/topics/unsubscribe', { body: { topic_key: '' } }))
    ], 'The tenant admin\'s OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:tenant-api is the complete authorization story (no tenant_acl permission key). A TenantAdmin record is itself tenant-bound, so cross-tenant leakage is structurally impossible; another recipient\'s id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Topics are the active, subscribable catalog; subscribe accepts an optional channels[] override, and both subscribe/unsubscribe are idempotent (the response reports was_already_subscribed / was_subscribed).'),
    folder('Support Tickets (tenant-scoped)', [
      item('List Support Tickets', req('GET', 'support-tickets', { query: [['search', '', true], ['status', '', true], ['priority', '', true], ['creatorType', '', true], ['creatorId', '', true]] })),
      item('Get Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Update Support Ticket', req('PUT', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3 } })),
      item('Patch Support Ticket', req('PATCH', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3 } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). status int enum: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. priority int enum: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response/status supplied. PATCH is a verb alias of the same PUT update (identical UpdateSupportTicketRequest).'),
    folder('FAQs (tenant-scoped)', [
      item('List FAQs', req('GET', 'faqs', { query: [['search', '', true], ['isActive', '', true], ['faqCategoryId', '', true]] })),
      item('Reorder FAQs', req('PUT', 'faqs/reorder', { body: { ids: [1, 2, 3] } })),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Create FAQ', req('POST', 'faqs', { body: { 'en.question': '', 'en.answer': '', 'ar.question': '', 'ar.answer': '', faq_category_id: null, sort_order: '0', is_active: '1' } })),
      item('Update FAQ', req('PUT', 'faqs/:id', { v: { id: '1' }, body: { 'en.question': '', 'en.answer': '', 'ar.question': '', 'ar.answer': '', faq_category_id: null, sort_order: '0', is_active: '1' } })),
      item('Toggle FAQ Active', req('PATCH', 'faqs/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete FAQ', req('DELETE', 'faqs/:id', { v: { id: '1' } })),
      item('List FAQ Categories', req('GET', 'faq-categories', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } })),
      item('Create FAQ Category', req('POST', 'faq-categories', { body: { 'en.name': '', 'ar.name': '', sort_order: '0', is_active: '1' } })),
      item('Update FAQ Category', req('PUT', 'faq-categories/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', sort_order: '0', is_active: '1' } })),
      item('Toggle FAQ Category Active', req('PATCH', 'faq-categories/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete FAQ Category', req('DELETE', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.question + {locale}.answer required per supported locale (en, ar). reorder rewrites sort_order for the given ids; all ids must belong to the tenant. faq_category_id is nullable.'),
    folder('Brands (tenant-scoped)', [
      item('List Brands', req('GET', 'brands', { query: [['search', '', true], ['isActive', '', true], ['websiteUrl', '', true]] })),
      item('Get Brand', req('GET', 'brands/:id', { v: { id: '1' } })),
      item('Create Brand', req('POST', 'brands', { formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'website_url', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, { key: 'image', type: 'file', src: [] }] })),
      item('Update Brand', req('PUT', 'brands/:id', { v: { id: '1' }, formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'website_url', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, { key: 'image', type: 'file', src: [] }] })),
      item('Toggle Brand Active', req('PATCH', 'brands/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Brand', req('DELETE', 'brands/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.name required per supported locale (en, ar); {locale}.description optional. slug auto-generated by eloquent-sluggable. image is a multipart file upload (logo). website_url nullable URL. is_active is tinyInteger (0/1).'),
    folder('Categories (tenant-scoped)', [
      item('List Categories', req('GET', 'category/categories', { query: [['search', '', true], ['isActive', '', true], ['parentId', '', true], ['dateRange', '', true]] })),
      item('Categories Dropdown', req('GET', 'category/categories/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['parentId', '', true]] })),
      item('Category Tree', req('GET', 'category/categories/tree')),
      item('Get Category', req('GET', 'category/categories/:id', { v: { id: '1' } })),
      item('Create Category', req('POST', 'category/categories', { formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, { key: 'image', type: 'file', src: [] }, { key: 'icon', type: 'file', src: [] }] })),
      item('Update Category', req('PUT', 'category/categories/:id', { v: { id: '1' }, formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, { key: 'image', type: 'file', src: [] }, { key: 'icon', type: 'file', src: [] }] })),
      item('Toggle Category Active', req('PATCH', 'category/categories/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Category', req('DELETE', 'category/categories/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. Self-referencing via parent_id (adjacency list); parent must belong to the same tenant and cannot be the category itself. {locale}.name + {locale}.slug required per supported locale (en, ar), unique per (tenant, locale, slug). image/icon are multipart file uploads. is_active is tinyInteger (0/1). tree returns the nested subtree (any depth) for the authenticated tenant.'),
    folder('Taxes (tenant-scoped)', [
      item('List Taxes', req('GET', 'taxes', { query: [['search', '', true], ['isActive', '', true], ['countryId', '', true]] })),
      item('Taxes Dropdown', req('GET', 'taxes/list-dropdown', { query: [['search', '', true]] })),
      item('Get Tax', req('GET', 'taxes/:tax', { v: { tax: '1' } })),
      item('Create Tax', req('POST', 'taxes', { body: { 'en.name': '', 'ar.name': '', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Update Tax', req('PUT', 'taxes/:tax', { v: { tax: '1' }, body: { 'en.name': '', 'ar.name': '', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Toggle Tax Active', req('PATCH', 'taxes/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Tax', req('DELETE', 'taxes/:tax', { v: { tax: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. No export endpoint on the tenant surface.'),
    folder('Products (tenant catalog)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['vendorId', '', true], ['brandId', '', true], ['categoryId', '', true], ['isFeatured', '', true], ['dateRange', '', true]] })),
      item('Products Dropdown', req('GET', 'product/products/list-dropdown', { query: [['search', '', true]] })),
      item('Export Products', req('GET', 'product/products/export', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['vendorId', '', true], ['brandId', '', true]] })),
      item('Import Products', req('POST', 'product/products/import', { formdata: importFile })),
      item('Product Import Result', req('GET', 'product/products/imports/:id', { v: { id: '1' } })),
      item('Get Product', req('GET', 'product/products/:id', { v: { id: '1' } })),
      item('Create Product', req('POST', 'product/products', { body: { 'en.name': '', 'ar.name': '', type: '1', status: '1', sku: '', slug: '', brand_id: '', categories: [], weight: '', weight_unit: '1', sort_order: '0', is_featured: '0', published_at: '' } })),
      item('Update Product', req('PUT', 'product/products/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', status: '1', sku: '', slug: '', brand_id: '', categories: [], sort_order: '0', is_featured: '0', published_at: '' } })),
      item('Publication Review', req('GET', 'product/products/:id/review', { v: { id: '1' } })),
      item('Older Publication Receipts', req('GET', 'product/products/:id/review/events', { v: { id: '1' }, query: [['before_id', '', true]] })),
      item('Publish Product', req('POST', 'product/products/:id/publish', { v: { id: '1' }, ...productReview })),
      item('Return Product for Correction', req('POST', 'product/products/:id/reject', { v: { id: '1' }, ...productReview })),
      item('Unpublish Product', req('POST', 'product/products/:id/unpublish', { v: { id: '1' } })),
      item('Delete Product', req('DELETE', 'product/products/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status ∈ ProductStatus (1=draft, 2=active, 3=inactive, 4=archived, 5=under_review). brand_id/categories must belong to the same tenant. weight_unit ∈ WeightUnit (1=g, 2=kg, 3=lb). image is multipart (nullable). publish/unpublish flip published_at. Permissions: catalog.products.{show,create,update,destroy,export,import}.'),
    folder('Product Variants', [
      item('List Variants', req('GET', 'product/products/:productId/variants', { query: [['search', '', true]], v: { productId: '1' } })),
      item('Generate Variants', req('POST', 'product/products/:productId/variants/generate', { v: { productId: '1' }, body: { matrix: { '1': [1, 2], '2': [3] } } })),
      item('Update Variant', req('PUT', 'product/products/:productId/variants/:variantId', { v: { productId: '1', variantId: '1' }, body: { 'en.name': '', sku: '', price: '0.00', compare_at_price: '', cost_price: '', weight: '', is_active: '1', sort_order: '0', attributeValues: [] } })),
      item('Delete Variant', req('DELETE', 'product/products/:productId/variants/:variantId', { v: { productId: '1', variantId: '1' } }))
    ], 'Nested under a tenant-owned product (productId). GenerateVariantsRequest.matrix is a map of attribute_id => [attribute_value_id, ...] — all values must belong to attributes in the current tenant. UpdateVariantRequest: {locale}.name optional, sku nullable, price/compare_at_price/cost_price numeric, attributeValues integer array (existing attribute_values ids). Wrong-tenant product → 404.'),
    folder('Product Images', [
      item('Upload Image', req('POST', 'product/products/:productId/images', { v: { productId: '1' }, formdata: [{ key: 'file', type: 'file', src: [] }, { key: 'alt_text', value: '', type: 'text' }] })),
      item('Reorder Images', req('PUT', 'product/products/:productId/images/reorder', { v: { productId: '1' }, body: { ids: [1, 2, 3] } })),
      item('Delete Image', req('DELETE', 'product/products/:productId/images/:imageId', { v: { productId: '1', imageId: '1' } }))
    ], 'Nested under a tenant-owned product (productId). upload: multipart `file` (image) + optional `alt_text`. reorder: ordered `ids` array rewrites sort order. delete: removes a single image by imageId. Wrong-tenant product → 404. Permission: catalog.products.update.'),
    folder('Attributes (tenant catalog)', [
      item('List Attributes', req('GET', 'product/attributes', { query: [['search', '', true]] })),
      item('Get Attribute', req('GET', 'product/attributes/:id', { v: { id: '1' } })),
      item('Create Attribute', req('POST', 'product/attributes', { body: { 'en.name': '', 'ar.name': '', type: '1', attribute_group_id: '', is_filterable: '0', is_required: '0', sort_order: '0', values: [{ 'en.label': '', 'en.value': '', color_hex: '', sort_order: '0' }] } })),
      item('Update Attribute', req('PUT', 'product/attributes/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', attribute_group_id: '', is_filterable: '0', is_required: '0', sort_order: '0' } })),
      item('Delete Attribute', req('DELETE', 'product/attributes/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). type ∈ AttributeType (1=select, 2=text, 3=color, 4=boolean). attribute_group_id nullable FK to attribute_groups in the same tenant. values[] optional inline creation (translatable label/value per locale, color_hex for color type).'),
    folder('Attribute Groups', [
      item('List Attribute Groups', req('GET', 'product/attribute-groups', { query: [['search', '', true]] })),
      item('Get Attribute Group', req('GET', 'product/attribute-groups/:id', { v: { id: '1' } })),
      item('Create Attribute Group', req('POST', 'product/attribute-groups', { body: { 'en.name': '', 'ar.name': '', sort_order: '0' } })),
      item('Update Attribute Group', req('PUT', 'product/attribute-groups/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', sort_order: '0' } })),
      item('Delete Attribute Group', req('DELETE', 'product/attribute-groups/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). sort_order nullable integer.'),
    folder('Attribute Values', [
      item('List Attribute Values', req('GET', 'product/attribute-values', { query: [['search', '', true]] })),
      item('Get Attribute Value', req('GET', 'product/attribute-values/:id', { v: { id: '1' } })),
      item('Create Attribute Value', req('POST', 'product/attribute-values', { body: { attribute_id: '1', 'en.label': '', 'en.value': '', 'ar.label': '', 'ar.value': '', color_hex: '', sort_order: '0' } })),
      item('Update Attribute Value', req('PUT', 'product/attribute-values/:id', { v: { id: '1' }, body: { attribute_id: '1', 'en.label': '', 'en.value': '', color_hex: '', sort_order: '0' } })),
      item('Delete Attribute Value', req('DELETE', 'product/attribute-values/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. attribute_id must exist in the current tenant. {locale}.label + {locale}.value required per supported locale (en, ar). color_hex nullable (max 7, for color-type attributes). sort_order nullable integer.'),
    folder('Flash Sales (tenant)', [
      item('List Flash Sales', req('GET', 'flash-sales', { query: [['search', '', true], ['status', '', true], ['dateRange', '', true]] })),
      item('Get Schedule Options', req('GET', 'flash-sales/schedule-options')),
      item('Get Flash Sale', req('GET', 'flash-sales/:id', { v: { id: '1' } })),
      item('Create Flash Sale Draft', req('POST', 'flash-sales', { body: { en: { name: 'Weekend flash sale' }, ar: { name: 'عرض نهاية الأسبوع' }, starts_at: '', ends_at: '', publish: false, allows_stacking: false, accepts_vendor_proposals: false } })),
      item('Update Flash Sale', req('PUT', 'flash-sales/:id', { v: { id: '1' }, body: { en: { name: 'Weekend flash sale' }, starts_at: '', ends_at: '', accepts_vendor_proposals: false } })),
      item('Publish or Schedule Flash Sale', req('POST', 'flash-sales/:id/activate', { v: { id: '1' } })),
      item('End Flash Sale', req('POST', 'flash-sales/:id/end', { v: { id: '1' } })),
      item('Cancel Flash Sale', req('POST', 'flash-sales/:id/cancel', { v: { id: '1' } })),
      item('Delete Draft or Archive Flash Sale', req('DELETE', 'flash-sales/:id', { v: { id: '1' } })),
      item('View Flash Sale Report', req('GET', 'flash-sales/:id/report', { v: { id: '1' } })),
      item('List Vendor Proposals', req('GET', 'flash-sales/:id/proposals', { v: { id: '1' } })),
      item('Approve Vendor Proposal', req('POST', 'flash-sales/:id/proposals/:proposalId/approve', { v: { id: '1', proposalId: '1' }, body: { revision: 1 } })),
      item('Reject Vendor Proposal', req('POST', 'flash-sales/:id/proposals/:proposalId/reject', { v: { id: '1', proposalId: '1' }, body: { revision: 1, reason: 'Please review the proposed quantity.' } }))
    ], 'Scoped to the authenticated tenant. Create with publish false for a draft. Activate publishes now or schedules the campaign. Proposal decisions accept a specific revision. The report separates held, paid, released, refunded, and historical units.'),
    folder('Flash Sale Products', [
      item('List Flash Sale Products', req('GET', 'flash-sales/:flashSaleId/products', { query: [['search', '', true]], v: { flashSaleId: '1' } })),
      item('Add Product to Flash Sale', req('POST', 'flash-sales/:flashSaleId/products', { v: { flashSaleId: '1' }, body: { variant_id: 1, sale_price: '80.00', stock_limit: 20, per_buyer_limit: 2, is_active: true } })),
      item('Preview Bulk Flash Sale Products', req('POST', 'flash-sales/:flashSaleId/products/bulk', { v: { flashSaleId: '1' }, body: { preview: true, products: [{ variant_id: 1, sale_price: '80.00', stock_limit: 20 }] } })),
      item('Apply Bulk Flash Sale Products', req('POST', 'flash-sales/:flashSaleId/products/bulk', { v: { flashSaleId: '1' }, body: { preview: false, products: [{ variant_id: 1, sale_price: '80.00', stock_limit: 20 }] } })),
      item('Update Flash Sale Product', req('PATCH', 'flash-sales/:flashSaleId/products/:variantId', { v: { flashSaleId: '1', variantId: '1' }, body: { stock_limit: 25 } })),
      item('Remove Product from Flash Sale', req('DELETE', 'flash-sales/:flashSaleId/products/:variantId', { v: { flashSaleId: '1', variantId: '1' } }))
    ], 'Nested under a tenant-owned flash sale (flashSaleId). StoreFlashSaleProductRequest: variant_id (exists in product_variants), sale_price numeric >= 0, stock_limit nullable integer >= 1, is_active ∈ 0|1. Wrong-tenant flash sale → 404.'),
    folder('Banners (tenant)', [
      item('List Banners', req('GET', 'banners', { query: [['search', '', true], ['isActive', '', true], ['placement', '', true], ['dateRange', '', true]] })),
      item('Find Banner Destinations', req('GET', 'banners/destinations', { query: [['type', 'product', false], ['search', '', true], ['id', '', true]] })),
      item('Get Banner', req('GET', 'banners/:id', { v: { id: '1' } })),
      item('Create Banner Draft', req('POST', 'banners', { formdata: [{ key: 'draft', value: '1', type: 'text' }, { key: 'en[title]', value: 'Shop the collection', type: 'text' }, { key: 'ar[title]', value: 'تسوق المجموعة', type: 'text' }, { key: 'en[subtitle]', value: '', type: 'text' }, { key: 'ar[subtitle]', value: '', type: 'text' }, { key: 'en[description]', value: '', type: 'text' }, { key: 'ar[description]', value: '', type: 'text' }, { key: 'link_url', value: '/shop', type: 'text' }, { key: 'link_target', value: '_self', type: 'text' }, { key: 'placement', value: '1', type: 'text' }, { key: 'sort_order', value: '1', type: 'text' }, { key: 'is_active', value: '1', type: 'text' }, { key: 'starts_at', value: '', type: 'text' }, { key: 'ends_at', value: '', type: 'text' }, { key: 'image', type: 'file', src: [] }, { key: 'mobile_image', type: 'file', src: [] }] })),
      item('Update Banner Draft', req('PUT', 'banners/:id', { v: { id: '1' }, body: { draft: 1, en: { title: 'Shop the collection' }, ar: { title: 'تسوق المجموعة' }, placement: 1, link_url: '/shop', link_target: '_self', sort_order: 1, is_active: 1 } })),
      item('Toggle Banner Active', req('PATCH', 'banners/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Banner', req('DELETE', 'banners/:id', { v: { id: '1' } }))
    ], 'The authenticated workspace supplies the tenant. Foreign banner IDs return 404. Save with draft=1, then publish through Storefront Design. For typed links send destination_type and destination_id from the destination picker. Send nested language objects in JSON or bracketed multipart keys such as en[title] and ar[title]. Upload image and mobile_image as multipart files. For file updates, POST the multipart body with _method=PUT. Placement uses BannerPlacement integers 1–6. Start and end are optional UTC dates. Sort order defaults to 1. Permissions: banners.{show,create,update,destroy}.'),
    folder('CMS Pages (tenant)', [
      item('List Pages', req('GET', 'cms/pages', { query: [['search', '', true], ['status', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Page', req('GET', 'cms/pages/:id', { v: { id: '1' } })),
      item('Create Page', req('POST', 'cms/pages', { body: { slug: 'about-us', sort_order: '0', 'en.title': 'About Us', 'en.slug': 'about-us', 'en.content': '<p>We are an independent store...</p>', 'en.meta_title': 'About Us', 'en.meta_description': 'Learn about our store', 'ar.title': 'من نحن', 'ar.slug': 'من-نحن' } })),
      item('Update Page', req('PUT', 'cms/pages/:id', { v: { id: '1' }, body: { 'en.title': 'About Us (revised)', sort_order: '0' } })),
      item('Transition Page Status', req('PATCH', 'cms/pages/:id/status', { v: { id: '1' }, body: { status: '1' } })),
      item('Publish Page', req('POST', 'cms/pages/:id/publish', { v: { id: '1' } })),
      item('Archive Page', req('POST', 'cms/pages/:id/archive', { v: { id: '1' } })),
      item('Delete Page', req('DELETE', 'cms/pages/:id', { v: { id: '1' } }))
    ], [
      "The tenant's own CMS pages (Modules/Cms, REQ-043-001): full CRUD plus the",
      'draft/published/archived lifecycle. Guard tenant-api; permissions',
      'cms-pages.{show,create,update,publish} (publish covers publish + archive + the generic',
      'status transition); destroy needs cms-pages.destroy. status int enum (CmsPageStatus):',
      '1=draft, 2=published, 3=archived.',
      'Allowed transitions: draft->published|archived, published->archived, archived->draft',
      '(restore); an illegal transition returns 422, a missing page 404.',
      'Writes: slug required kebab-case max 255 unique per tenant; {locale}.title +',
      '{locale}.slug required per supported locale (en, ar) - an omitted slug is derived from',
      'the title; {locale}.content/meta_title (max 255)/meta_description (max 1000) optional.',
      'status is NEVER accepted in the body - pages start as draft and move via the lifecycle',
      'endpoints. List filters (camelCase): search (slug/title), status, dateRange[2] on',
      'created_at, per_page (default 10).',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant context.',
      'Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('CMS Navigation Menus (tenant)', [
      item('List Navigation Menus', req('GET', 'cms/navigation-menus', { query: [['search', '', true], ['location', '', true], ['isActive', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Navigation Menu', req('GET', 'cms/navigation-menus/:id', { v: { id: '1' } })),
      item('Create Navigation Menu', req('POST', 'cms/navigation-menus', { body: { location: 'header', is_active: '1', 'en.name': 'Main Menu', 'en.slug': 'main-menu', 'ar.name': 'القائمة الرئيسية', 'ar.slug': 'main-menu', items: [{ label: 'Home', url: 'https://store.example.com/', target: '_self', is_active: '1', sort_order: '0' }, { label: 'About Us', entity_type: '1', entity_id: '1', sort_order: '1' }] } })),
      item('Update Navigation Menu', req('PUT', 'cms/navigation-menus/:id', { v: { id: '1' }, body: { 'en.name': 'Main Menu (revised)', items: [{ label: 'Home', url: 'https://store.example.com/', sort_order: '0' }, { label: 'About Us', entity_type: '1', entity_id: '1', sort_order: '1' }] } })),
      item('Toggle Menu Active', req('PATCH', 'cms/navigation-menus/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Navigation Menu', req('DELETE', 'cms/navigation-menus/:id', { v: { id: '1' } }))
    ], [
      "Tenant's navigation menus with nested, ordered items (REQ-043-003). Guard tenant-api;",
      'permissions navigation-menus.{show,create,update,destroy}; toggle-is-active needs',
      'navigation-menus.update. location: required snake_case machine key unique per tenant',
      '(e.g. header, footer). {locale}.name + {locale}.slug required per locale (en, ar), slug',
      'derived from name when omitted. is_active 0|1. items[] is optional and sending it',
      'REPLACES the whole item set: each item has label (required, max 255), url (nullable',
      'URL, max 255), entity_type in the storable NavigationMenuItemLinkType set',
      '(1=cms_page, 2=category) with entity_id required_with entity_type - the linked record',
      'must exist in the SAME tenant (a foreign id is reported as unknown, never forbidden),',
      'nullable parent_id/sort_order, target in _self|_blank|_parent|_top, is_active 0|1.',
      'show resolves each item\'s link target for the management UI. List filters:',
      'search (location/name), location, isActive, dateRange, per_page (default 10).',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant context.',
      'Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('CMS Content Blocks (tenant)', [
      item('List Content Blocks', req('GET', 'cms/content-blocks', { query: [['search', '', true], ['type', '', true], ['isActive', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Content Block', req('GET', 'cms/content-blocks/:id', { v: { id: '1' } })),
      item('Create Content Block', req('POST', 'cms/content-blocks', { body: { key: 'footer_text', type: '1', is_active: '1', 'en.content': 'Shop with confidence.', 'ar.content': 'تسوق بثقة.' } })),
      item('Update Content Block', req('PUT', 'cms/content-blocks/:id', { v: { id: '1' }, body: { 'en.content': 'Shop with confidence. Free returns!', type: '2' } })),
      item('Toggle Block Active', req('PATCH', 'cms/content-blocks/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Content Block', req('DELETE', 'cms/content-blocks/:id', { v: { id: '1' } }))
    ], [
      "Tenant's reusable content blocks (REQ-043-002): key-addressed translatable fragments",
      'rendered by the storefront. Guard tenant-api; permissions',
      'content-blocks.{show,create,update,destroy}; toggle-is-active needs',
      'content-blocks.update. key: required snake_case machine identifier (max 255, e.g.',
      'footer_text), unique per tenant not globally. type in ContentBlockType (1=html, 2=text,',
      '3=markdown). {locale}.content optional per locale (en, ar). is_active 0|1. List',
      'filters: search (key/content), type, isActive, dateRange, per_page (default 10).',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant context.',
      'Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Loyalty Program (tenant)', [
      item('Get Program', req('GET', 'loyalty/program')),
      item('Update Program', req('PUT', 'loyalty/program', { body: { code: 'SAVE4LESS', currency_id: 1, timezone: 'Africa/Cairo' } })),
      item('Pause Program', req('POST', 'loyalty/program/pause')),
      item('Resume Program', req('POST', 'loyalty/program/resume')),
      item('Deactivate Program', req('POST', 'loyalty/program/deactivate')),
      item('Begin Program Wind-Down', req('POST', 'loyalty/program/wind-down', { body: { outstanding_points_disposition: '1', wind_down_ends_at: '2026-09-30' } })),
      item('List Program Versions', req('GET', 'loyalty/program/versions', { query: [['per_page', '15', true]] })),
      item('Create Draft Version', req('POST', 'loyalty/program/versions', { body: { earn_numerator: '1', earn_denominator: '1', value_numerator: '1', value_denominator: '100', minimum_redemption_points: '1000', redemption_increment: '100', percentage_cap: '10.00', reservation_ttl_minutes: '30', expiry_days: '365', minimum_grace_days: '0', qualification_metric: '2', negative_floor: '0', adjustment_threshold_points: '10000', fund_discount: '1', fund_tax: '0', fund_shipping: '0', fund_fees: '0', fund_gift_card: '0', fund_loyalty: '0', redeem_discount: '1', redeem_tax: '0', redeem_shipping: '0', redeem_fees: '0', stacking_allowed: '0', first_order_bonus_enabled: '1', maker_checker_required: '1', tenant_funded: '1' } })),
      item('Get Program Version', req('GET', 'loyalty/program/versions/:version', { v: { version: '{{loyaltyVersionId}}' } })),
      item('Activate Program Version', req('POST', 'loyalty/program/versions/:version/activate', { v: { version: '{{loyaltyVersionId}}' } }))
    ], [
      "Points program configuration and lifecycle (Modules/Loyalty): each tenant has ONE",
      'program mutated through immutable versions. Guard tenant-api; permissions',
      'loyalty.program.{show,manage,activate} - manage covers update + version creation,',
      'activate covers pause/resume/deactivate/wind-down/version activation. Program status',
      '(LoyaltyProgramStatus): 1=draft, 2=scheduled, 3=active, 4=paused, 5=winding_down,',
      '6=inactive. PUT /loyalty/program accepts only code (max 64), currency_id',
      '(exists:currencies,id), timezone. wind-down body: outstanding_points_disposition in',
      'LoyaltyOutstandingPointsDisposition (1=redeem_during_wind_down,',
      '2=expire_at_published_deadline, 3=migrate_to_replacement_program); wind_down_ends_at',
      '(future date) required for 1|2; replacement_program (uuid) required for 3.',
      'pause/resume/deactivate carry no body. Version creation: earn_numerator/',
      'earn_denominator/value_numerator/value_denominator required ints >= 1; all fund_*/',
      'redeem_*/stacking_allowed/first_order_bonus_enabled/maker_checker_required/',
      'tenant_funded are 0|1 ints; qualification_metric (1=rolling_points, 2=rolling_spend).',
      'Version status (LoyaltyProgramVersionStatus): 1=draft, 2=pending_approval, 3=scheduled,',
      '4=active, 5=retired. Versions list supports per_page (default 15); version ids in URLs',
      'are UUIDs. Tenant-scoped endpoint. Resources are resolved only within the current',
      'tenant context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Loyalty Tiers (tenant)', [
      item('List Tiers', req('GET', 'loyalty/tiers', { query: [['search', '', true], ['per_page', '15', true]] })),
      item('Create Tier', req('POST', 'loyalty/tiers', { body: { code: 'GOLD', qualification_metric: '2', threshold_value: '5000', earn_multiplier_numerator: '3', earn_multiplier_denominator: '2', evaluation_window_days: '365', grace_period_days: '30', benefit_codes: ['FREE_SHIPPING', 'EARLY_ACCESS'], sort_order: '1', translations: [{ locale: 'en', name: 'Gold', description: 'Top spenders' }, { locale: 'ar', name: 'الذهبي', description: 'أفضل العملاء' }] } })),
      item('Get Tier', req('GET', 'loyalty/tiers/:tier', { v: { tier: '{{loyaltyTierId}}' } })),
      item('Update Tier', req('PUT', 'loyalty/tiers/:tier', { v: { tier: '{{loyaltyTierId}}' }, body: { threshold_value: '7500', translations: [{ locale: 'en', name: 'Gold', description: 'Raised threshold' }] } })),
      item('Deactivate Tier', req('POST', 'loyalty/tiers/:tier/deactivate', { v: { tier: '{{loyaltyTierId}}' } }))
    ], [
      "Membership tiers of the tenant's loyalty program. Guard tenant-api; permissions",
      'loyalty.tiers.{show,manage}. qualification_metric in LoyaltyQualificationMetric',
      '(1=rolling_points, 2=rolling_spend); tier status (LoyaltyTierStatus): 1=active,',
      '2=inactive. Create: code required (max 64), qualification_metric, threshold_value',
      '(int >= 0), earn_multiplier_numerator/denominator (int >= 1), and translations[]',
      'required - each {locale in en|ar (distinct), name required max 255, description',
      'optional max 5000}; optional evaluation_window_days, grace_period_days,',
      'benefit_codes[] (max 64 each, distinct), sort_order, effective_from/effective_to',
      '(end after start). Update: same fields, all sometimes. deactivate is the removal path',
      '(no body). Tier ids in URLs are UUIDs; listing is ordered by sort_order and paginated',
      'via per_page (default 15). Tenant-scoped endpoint. Resources are resolved only within',
      'the current tenant context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Loyalty Accounts (tenant)', [
      item('List Accounts', req('GET', 'loyalty/accounts', { query: [['search', '', true], ['status', '', true], ['tier_id', '', true], ['per_page', '15', true]] })),
      item('Get Account', req('GET', 'loyalty/accounts/:account', { v: { account: '{{loyaltyAccountId}}' } })),
      item('Suspend Account', req('POST', 'loyalty/accounts/:account/suspend', { v: { account: '{{loyaltyAccountId}}' }, body: { reason: 'Suspected points farming on account' } })),
      item('Resume Account', req('POST', 'loyalty/accounts/:account/resume', { v: { account: '{{loyaltyAccountId}}' } })),
      item('Submit Account Adjustment', req('POST', 'loyalty/accounts/:account/adjustments', { v: { account: '{{loyaltyAccountId}}' }, body: { points: '-250', reason_code: '1', explanation: 'Goodwill credit reversal for order #1024', credit_expiry_policy: '1', credit_expires_at: null, idempotency_key: 'adj-2026-000042' } }))
    ], [
      "Customer loyalty accounts (points balances) under the tenant's program. Guard",
      'tenant-api; permissions loyalty.accounts.{view,manage-status,adjust}. status int enum',
      '(LoyaltyAccountStatus): 1=active, 2=suspended, 3=closed. suspend takes reason',
      '(required, max 1000); resume takes no body. Adjustment submit is the maker step:',
      'points required integer NOT 0 (positive=credit, negative=debit), reason_code int >= 1,',
      'explanation required max 2000, credit_expiry_policy (1=follow program expiry window,',
      '2=explicit credit_expires_at, 3=never expires), credit_expires_at nullable future',
      'date, idempotency_key required max 128 (replays are deduplicated). Adjustments at or',
      'above the version threshold stay pending for checker approval (see Adjustments',
      'folder). List filters are read directly by the service in snake_case: status, tier_id',
      '(internal int tier id), plus per_page (default 15). Account ids in URLs are UUIDs.',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Loyalty Adjustments (tenant)', [
      item('List Adjustments', req('GET', 'loyalty/adjustments', { query: [['search', '', true], ['status', '', true], ['per_page', '15', true]] })),
      item('Approve Adjustment', req('POST', 'loyalty/adjustments/:adjustment/approve', { v: { adjustment: '{{loyaltyAdjustmentId}}' }, body: { decision_note: 'Verified against order #1024 refund record', password: '{{tenantPassword}}' } })),
      item('Reject Adjustment', req('POST', 'loyalty/adjustments/:adjustment/reject', { v: { adjustment: '{{loyaltyAdjustmentId}}' }, body: { decision_note: 'Insufficient evidence for the debit', password: '{{tenantPassword}}' } }))
    ], [
      'Maker-checker queue for manual point adjustments. Guard tenant-api; listing needs',
      'loyalty.accounts.adjust; approve/reject need loyalty.accounts.approve-large-adjustment.',
      'status int enum (LoyaltyAdjustmentStatus): 1=pending, 2=approved, 3=rejected, 4=posted,',
      '5=cancelled. Both decisions REQUIRE step-up authentication: decision_note (required,',
      'max 2000) AND password (must match the authenticated tenant admin\'s current password',
      '- current_password:tenant-api). List filter: status (snake_case, applied directly),',
      'plus per_page (default 15). Adjustment ids in URLs are UUIDs. Tenant-scoped endpoint.',
      'Resources are resolved only within the current tenant context. Cross-tenant resource',
      'access returns 404.'
    ].join('\n')),
    folder('Loyalty Reports & Exports (tenant)', [
      item('Get Liability', req('GET', 'loyalty/liability')),
      item('Get Reconciliation', req('GET', 'loyalty/reconciliation')),
      item('Get Points Aging', req('GET', 'loyalty/reports/aging')),
      item('Get Engagement', req('GET', 'loyalty/reports/engagement')),
      item('Request Export', req('POST', 'loyalty/exports', { body: { report_type: '1', filters: { status: '1' } } })),
      item('Get Export', req('GET', 'loyalty/exports/:export', { v: { export: '{{loyaltyExportId}}' } })),
      item('Download Export', req('GET', 'loyalty/exports/:export/download', { v: { export: '{{loyaltyExportId}}' } }))
    ], [
      'Liability, aging, engagement, reconciliation and queued CSV exports. Guard tenant-api;',
      'permissions loyalty.liability.view (liability + aging), loyalty.reports.view',
      '(engagement), loyalty.reconcile, loyalty.export. liability/aging/reconciliation take',
      'no filters (aging buckets are fixed 7/30/60/90 days). Exports run on the exports',
      'queue: POST returns 202 with a public_id. report_type int: 1=ledger transactions,',
      '2=accounts, 3=point lots, 4=adjustment requests (anything else fails the job); the',
      'optional filters array is stored with the request. Export status',
      '(LoyaltyExportStatus): 1=queued, 2=processing, 3=completed, 4=failed, 5=expired.',
      'Download streams the CSV from tenant-isolated storage (formula-neutralized) only',
      'while the export is completed and un-expired. Export ids in URLs are UUIDs.',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Reviews (tenant moderation)', [
      item('List Reviews', req('GET', 'reviews', { query: [['search', '', true], ['status', '', true], ['productId', '', true], ['userId', '', true], ['rating', '', true], ['isVerifiedPurchase', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Review', req('GET', 'reviews/:review', { v: { review: '1' } })),
      item('Approve Review', req('PUT', 'reviews/:review/approve', { v: { review: '1' } })),
      item('Reject Review', req('PUT', 'reviews/:review/reject', { v: { review: '1' }, body: { reason: 'Violates the content policy' } })),
      item('Respond to Review', req('POST', 'reviews/:review/respond', { v: { review: '1' }, body: { body: 'Thank you for your feedback! Our support team will contact you.' } }))
    ], [
      'The tenant moderation surface for product reviews (Modules/Review) - the only',
      'authority that moves a review status after submission. Guard tenant-api; permissions',
      'reviews.{show,approve,reject,respond}. status int enum (ReviewStatus): 1=pending,',
      '2=approved, 3=rejected, 4=hidden. approve (PUT, no body) and reject (PUT, reason',
      'required max 1000) are the moderation actions; respond posts a public store reply',
      '(body required max 3000, 201). List filters (ReviewFilter, camelCase): search',
      '(title/body/author name+email), status, productId, userId, rating (1-5),',
      'isVerifiedPurchase, dateRange, per_page (default 15). Review ids are plain ints.',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Review Settings (tenant)', [
      item('Get Review Settings', req('GET', 'review-settings')),
      item('Update Review Settings', req('PUT', 'review-settings', { body: { review_auto_approve: true } }))
    ], [
      "The per-tenant review_auto_approve flag (Modules/Review): when true, newly submitted",
      'reviews are approved immediately with no moderation step. Guard tenant-api;',
      'permission review_settings.manage covers both GET and PUT. PUT body:',
      'review_auto_approve required boolean (true/false); the response always echoes the',
      'effective value as a boolean. There is no id segment - the tenant is the JWT one.',
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Product Questions (tenant moderation)', [
      item('List Questions', req('GET', 'questions', { query: [['search', '', true], ['status', '', true], ['productId', '', true], ['userId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Get Question', req('GET', 'questions/:question', { v: { question: '1' } })),
      item('Publish Question', req('PUT', 'questions/:question/publish', { v: { question: '1' } })),
      item('Answer Question', req('POST', 'questions/:question/answer', { v: { question: '1' }, body: { answer: 'Yes, it ships with a 2-year warranty.' } }))
    ], [
      'Q&A moderation (Modules/Review): customer product questions and the tenant\'s official',
      'answers. Guard tenant-api; permissions reviews.show (list/get), reviews.approve',
      '(publish), reviews.respond (answer). status int enum (ProductQuestionStatus):',
      '1=pending, 2=published, 3=hidden; publish (PUT, no body) makes a pending question',
      'public. answer: answer required string max 3000 (201) - the tenant answers as the',
      'store. List filters (ProductQuestionFilter, camelCase): search (question text),',
      'status, productId, userId, dateRange, per_page (default 15). Question ids are plain',
      'ints. Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Return Policy (tenant)', [
      item('Get Return Policy', req('GET', 'return-policy'))
    ], [
      "The tenant's active return window (Modules/OrderReturn, REQ-053-006). Guard",
      'tenant-api; permission return_policy.manage. Read-only today: returns',
      'return_window_days resolved for the current tenant (module config now; becomes a',
      'per-tenant Settings (032) lookup behind this same endpoint without a contract',
      'change). No query params, no body. Tenant-scoped endpoint. Resources are resolved',
      'only within the current tenant context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Dashboard Widgets (tenant)', [
      item('Get Dashboard Widget', req('GET', 'dashboard/widgets/:key', { v: { key: 'overview' }, query: [['period', 'today', false]] }))
    ], [
      'Single-widget dashboard reads for the tenant surface (Modules/Dashboard). Guard',
      'tenant-api; permission dashboard.show. {key} in overview, revenue, orders, low_stock,',
      'products, support - an unknown key is 404. period in today|7d|30d (default today).',
      'Responses carry {key, period, available, data, generated_at, cache_ttl_seconds} and',
      'are cached per actor/tenant/widget/period (default TTL 300s). Tenant-scoped',
      'endpoint. Resources are resolved only within the current tenant context.',
      'Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Gift Card Policies (tenant)', [
      item('Get Gift Card Policy', req('GET', 'gift-card-policies/:type', { v: { type: 'compensatory' } })),
      item('Update Gift Card Policy', req('PUT', 'gift-card-policies/:type', { v: { type: 'compensatory' }, body: { denominations: ['25.00', '50.00', '100.00'], minimum_amount: '10.00', maximum_amount: '10000.00', expiry_days: '365', purchase_refundable: '0', stacking_enabled: '1', notify_on_issue: '1', notify_on_redemption: '1', notify_before_expiry: '1', maximum_cards_per_order: '3', reservation_ttl_minutes: '30', status: '1' } }))
    ], [
      "Per-tenant issue policy for one gift card type (Modules/GiftCard). Guard tenant-api;",
      'permissions gift-card-policies.{show,update}. {type} in purchased|compensatory',
      '(GiftCardType 1|2) - anything else 404s at the route constraint. PUT body (all',
      'sometimes): denominations[] (max 20, each decimal gt 0), minimum_amount /',
      'maximum_amount (decimal, max >= min), expiry_days (int >= 1), purchase_refundable,',
      'stacking_enabled, notify_on_issue, notify_on_redemption, notify_before_expiry (0|1',
      'ints), maximum_cards_per_order (1-20), reservation_ttl_minutes (5-1440), status',
      "('1'|'2'|active|inactive). GET returns 404 until a policy row exists for the type.",
      'Tenant-scoped endpoint. Resources are resolved only within the current tenant',
      'context. Cross-tenant resource access returns 404.'
    ].join('\n')),
    folder('Tenant Suspension State', [
      item('Get My Suspension State', req('GET', 'me/suspension-state'))
    ], [
      "Self-check of the authenticated tenant's platform standing (Modules/Tenant). Guard",
      'tenant-api; permission my-tenant-management.show. GET only, no params: returns',
      "{status: 'active'|'suspended', reason, remediation} - reason/remediation are null",
      'while active. The tenant comes from the authenticated context; there is no id',
      'segment to get wrong, and a missing tenant context is 404.'
    ].join('\n')),
    folder('Search Query Log (tenant)', [
      item('List Search Query Log', req('GET', 'search/query-log', { query: [['search', '', true], ['zeroResultsOnly', 'true', true], ['dateRange', '', true], ['per_page', '15', true]] }))
    ], [
      "The tenant's own storefront search log (Modules/Search, REQ-037-005). Guard",
      'tenant-api; permission search-query-log.show. Filters (camelCase): zeroResultsOnly',
      '(bool - only queries that returned 0 hits), dateRange[2] on created_at, per_page',
      '(default 15). A ?tenantId= that names another tenant is answered 404, never a',
      'filtered-empty 200 and never 403 (anti-enumeration). Tenant-scoped endpoint.',
      'Resources are resolved only within the current tenant context. Cross-tenant resource',
      'access returns 404.'
    ].join('\n')),
    folder('Inventory Locations (tenant)', [
      item('List Locations', req('GET', 'inventory/locations', { query: [['search', '', true], ['type', '', true], ['isActive', '', true]] })),
      item('Get Location', req('GET', 'inventory/locations/:id', { v: { id: '1' } })),
      item('Create Location', req('POST', 'inventory/locations', { body: { code: '', name: { en: '', ar: '' }, type: '1', tenant_branch_id: '', is_active: '1' } })),
      item('Update Location', req('PUT', 'inventory/locations/:id', { v: { id: '1' }, body: { code: '', name: { en: '' }, type: '1', tenant_branch_id: '', is_active: '1' } })),
      item('Delete Location', req('DELETE', 'inventory/locations/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id auto-merged from auth. StoreInventoryLocationRequest: code (required, max 50, unique per tenant), name (translatable array; name.en required, name.ar nullable), type ∈ InventoryLocationType (1=warehouse, 2=store, 3=virtual), tenant_branch_id nullable FK, is_active nullable boolean. Permissions: inventory.locations.{show,create,update,destroy}.'),
    folder('Inventory Balances (tenant)', [
      item('List Balances', req('GET', 'inventory/balances', { query: [['search', '', true], ['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] })),
      item('Get Balance by Variant', req('GET', 'inventory/balances/:variantId', { v: { variantId: '1' } }))
    ], 'Force-scoped to the authenticated tenant. show returns the balance aggregate for a single variant (across the tenant\'s locations). lowStock filters to balances at/below their threshold. Permission: inventory.balances.show.'),
    folder('Inventory Adjustments (tenant)', [
      item('List Adjustments', req('GET', 'inventory/adjustments', { query: [['search', '', true], ['status', '', true], ['locationId', '', true], ['dateRange', '', true]] })),
      item('Create Adjustment', req('POST', 'inventory/adjustments', { body: { reason: '', notes: '', items: [{ variant_id: '1', quantity_change: '0' }] } })),
      item('Get Adjustment', req('GET', 'inventory/adjustments/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. StoreInventoryAdjustmentRequest: reason (required, max 255), notes nullable, items[] required (min 1) — each item has variant_id (must belong to this tenant) and quantity_change (integer, NOT 0; positive = stock in, negative = stock out). status ∈ InventoryAdjustmentStatus (1=pending, 2=applied). Permissions: inventory.adjustments.{show,create}.'),
    folder('Inventory Movements (tenant)', [
      item('List Movements', req('GET', 'inventory/movements', { query: [['type', '', true], ['variantId', '', true], ['locationId', '', true], ['dateRange', '', true], ['search', '', true]] }))
    ], 'Read-only audit trail of every stock movement (in/out/transfer/adjustment/return). Force-scoped to the authenticated tenant. type ∈ InventoryMovementType (1=in, 2=out, 3=transfer, 4=adjustment, 5=return, 6=transfer_in, 7=transfer_out, 8=adjustment_in, 9=adjustment_out). Permission: inventory.movements.show.'),
    folder('Coupons', [
      item('List Coupon Batches', req('GET', 'coupons/batches', { query: [['page', '1', true], ['per_page', '15', true]] })),
      item('Create Coupon Batch', req('POST', 'coupons/batches', { body: { batch_name: 'Studio welcome', quantity: 25, prefix: 'WELCOME', request_id: '{{$guid}}', en: { name: 'Studio welcome' }, ar: { name: 'ترحيب المتجر' }, type: 'percentage', value: '15', is_active: '1' } })),
      item('Download Coupon Batch CSV', req('GET', 'coupons/batches/:id/export', { v: { id: '1' } })),
      item('List Coupons', req('GET', 'coupons', { query: [['search', '', true], ['type', '', true], ['isActive', '', true], ['active', '', true], ['firstOrderOnly', '', true], ['valueRange[]', '10', true], ['valueRange[]', '500', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '15', true]] })),
      item('Create Coupon', req('POST', 'coupons', { body: { 'en.name': 'Summer Sale 10% Off', 'ar.name': 'خصم الصيف 10%', 'en.description': '10% off carts over 100', 'ar.description': '', code: 'SUMMER10', type: 'percentage', value: '10', min_order_amount: '100.00', max_discount_amount: '50.00', usage_limit_global: 1000, usage_limit_per_user: 1, is_active: '1', is_stackable: '0', first_order_only: '0', starts_at: '2026-09-01 00:00:00', ends_at: '2026-09-30 23:59:59', product_ids: [1], category_ids: [1] } })),
      item('Show Coupon', req('GET', 'coupons/:id', { v: { id: '1' } })),
      item('Update Coupon', req('PUT', 'coupons/:id', { v: { id: '1' }, body: { 'en.name': 'Summer Sale 10% Off', 'ar.name': 'خصم الصيف 10%', 'en.description': '10% off carts over 100', 'ar.description': '', code: 'SUMMER10', type: 'percentage', value: '10', min_order_amount: '100.00', max_discount_amount: '50.00', usage_limit_global: 1000, usage_limit_per_user: 1, is_active: '1', is_stackable: '0', first_order_only: '0', starts_at: '2026-09-01 00:00:00', ends_at: '2026-09-30 23:59:59', product_ids: [1], category_ids: [1] } })),
      item('Delete Coupon', req('DELETE', 'coupons/:id', { v: { id: '1' } })),
      item('Coupon Redemptions', req('GET', 'coupons/:id/redemptions', { v: { id: '1' }, query: [['search', '', true], ['userId', '', true], ['orderId', '', true], ['status', '', true], ['amountRange[]', '1', true], ['amountRange[]', '100', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '10', true]] })),
      item('Export Coupons', req('GET', 'coupons/export', { query: [['search', '', true], ['type', '', true], ['isActive', '', true], ['active', '', true], ['expired', '', true], ['firstOrderOnly', '', true], ['valueRange[]', '10', true], ['valueRange[]', '500', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true]] }))
    ], 'Discount coupons (Modules/Coupon, REQ-042). Guard auth:tenant-api; permissions coupons.{show,create,update,destroy,redemptions.show,export}. type is a STRING enum: percentage | fixed | free_shipping — value is a percent <= 100 for percentage, a money amount for fixed, ignored for free_shipping. code: max 64, [A-Za-z0-9_-], uppercased before save, unique PER TENANT (422 when taken). {locale}.name required per locale (en, ar). product_ids[]/category_ids[] must belong to the same tenant (cross-tenant linkage rejected at validation). Redemptions status STRING enum: pending (reserved), confirmed (permanent), released (reverted); deleting a coupon that has redemptions is a 422 business-rule refusal. Export is a GET xlsx stream (throttle 10/min) honoring the index filters plus expired. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. Coupon codes are unique per tenant.'),
    folder('Promotions', [
      item('List Promotions', req('GET', 'promotions', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '15', true]] })),
      item('Create Promotion', req('POST', 'promotions', { body: { name: 'Summer Bundle Deal', type: 'cart_percentage', status: '1', priority: 10, is_stackable: false, starts_at: '2026-09-01 00:00:00', ends_at: '2026-09-30 23:59:59', rules: [{ condition_type: 'cart_subtotal', payload_json: { min: '100.00' } }], rewards: [{ reward_type: 'order_discount', payload_json: { type: 'percentage', value: '10' } }] } })),
      item('Show Promotion', req('GET', 'promotions/:promotion', { v: { promotion: '1' } })),
      item('Update Promotion', req('PUT', 'promotions/:promotion', { v: { promotion: '1' }, body: { name: 'Summer Bundle Deal', type: 'cart_percentage', status: '1', priority: 10, is_stackable: false, starts_at: '2026-09-01 00:00:00', ends_at: '2026-09-30 23:59:59', rules: [{ condition_type: 'cart_subtotal', payload_json: { min: '100.00' } }], rewards: [{ reward_type: 'order_discount', payload_json: { type: 'percentage', value: '10' } }] } })),
      item('Delete Promotion', req('DELETE', 'promotions/:promotion', { v: { promotion: '1' } })),
      item('Activate Promotion', req('POST', 'promotions/:id/activate', { v: { id: '1' } }))
    ], 'Rule/reward cart promotions (Modules/Promotion, REQ-046). Guard auth:tenant-api; permissions promotions.{show,create,update,destroy} — activate rides promotions.update. status int enum: 1=draft, 2=active, 3=ended, 4=cancelled. type is a free-form string (max 100), NOT an enum. A promotion is born a draft: create accepts status 1 only, and going live MUST run POST /promotions/{id}/activate, which rejects overlaps with non-stackable active promotions at the same priority (422 with a conflicting_promotion field); update accepts status 1/3/4 only. rules[].condition_type and rewards[].reward_type are strings (max 100) each with a payload_json object. Filters: search (matches name, type, tenant), status, type, dateRange[2] on created_at, per_page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Price Lists', [
      item('List Price Lists', req('GET', 'price-lists', { query: [['search', '', true], ['userGroupId', '', true], ['currencyId', '', true], ['isActive', '', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '15', true]] })),
      item('Create Price List', req('POST', 'price-lists', { body: { name: 'Wholesale Tier A', currency_id: 1, audience_type: 2, user_group_id: 1, priority: 10, is_active: true, valid_from: '2026-09-01', valid_to: '2026-12-31' }, description: 'Audience type is 1 for everyone in the store or 2 for a same-tenant customer group. Dates are inclusive in the store timezone.' })),
      item('Show Price List', req('GET', 'price-lists/:id', { v: { id: '1' }, query: [['include_items', '0']] })),
      item('Update Price List', req('PUT', 'price-lists/:id', { v: { id: '1' }, body: { expected_revision: 1, name: 'Wholesale Tier A', priority: 10 }, description: 'Set expected_revision to the current list revision. A stale write returns 409 with data.current_revision.' })),
      item('Delete Price List', req('DELETE', 'price-lists/:id', { v: { id: '1' }, query: [['expected_revision', '1']] })),
      item('List Price List Items', req('GET', 'price-lists/:id/items', { v: { id: '1' }, query: [['page', '1'], ['per_page', '25'], ['include_revision', '1']], description: 'include_revision=1 returns the item page and its list revision together.' })),
      item('Upsert Price List Items', req('POST', 'price-lists/:id/items', { v: { id: '1' }, body: { expected_revision: 1, items: [{ variant_id: 1, price: '199.99', min_quantity: 2, create_only: true }] }, description: 'Upsert up to 200 rows using the current expected_revision. Omitted rows stay in the list. Use create_only when adding a variant.' })),
      item('Remove Price List Item', req('DELETE', 'price-lists/:id/items/:item', { v: { id: '1', item: '1' }, query: [['expected_revision', '1']], description: 'Use the current list revision. A missing row returns 404.' }))
    ], 'Tenant price lists. Audience is explicit and dates are inclusive in the store timezone. Item writes upsert and remove individual rows. Send the current expected_revision for each mutation. Missing cross-tenant resources return 404. Requires the corresponding price_lists permission.'),
    folder('Price List Drafts', [
      item('Create Draft Price List', req('POST', 'price-lists/drafts', { body: { name: 'Wholesale Tier A', currency_id: 1, audience_type: 2, user_group_id: 1, priority: 10, is_active: true } })),
      item('List Versions', req('GET', 'price-lists/:id/versions', { v: { id: '1' } })),
      item('Open Draft', req('POST', 'price-lists/:id/draft', { v: { id: '1' }, body: { expected_revision: 1 } })),
      item('Update Draft', req('PUT', 'price-lists/:id/draft', { v: { id: '1' }, body: { expected_revision: 2, name: 'Wholesale Tier A' } })),
      item('List Draft Quantity Breaks', req('GET', 'price-lists/:id/draft/items', { v: { id: '1' }, query: [['page', '1'], ['per_page', '25']] })),
      item('Upsert Draft Quantity Breaks', req('POST', 'price-lists/:id/draft/items', { v: { id: '1' }, body: { expected_revision: 2, items: [{ variant_id: 1, min_quantity: 6, price: '20.00' }, { variant_id: 1, min_quantity: 12, price: '18.00' }] } })),
      item('Remove Draft Quantity Break', req('DELETE', 'price-lists/:id/draft/items/:item', { v: { id: '1', item: '1' }, query: [['expected_revision', '2']] })),
      item('Preview Buyer Price', req('POST', 'price-lists/:id/preview', { v: { id: '1' }, body: { version_id: 2, customer_id: 1, variant_id: 1, currency_id: 1, quantity: 12 } })),
      item('Publish or Schedule Draft', req('POST', 'price-lists/:id/draft/publish', { v: { id: '1' }, body: { expected_revision: 2 }, description: 'For a scheduled release, add activates_at as a future ISO 8601 date and time with an offset.' })),
      item('Roll Back to Earlier Version', req('POST', 'price-lists/:id/versions/:version/rollback', { v: { id: '1', version: '1' }, body: { expected_revision: 3 } })),
      item('Cancel Scheduled Version', req('POST', 'price-lists/:id/versions/:version/cancel', { v: { id: '1', version: '2' }, body: { expected_revision: 3 } })),
      item('Start CSV Dry Run', req('POST', 'price-lists/:id/draft/imports', { v: { id: '1' }, formdata: [{ key: 'file', type: 'file', src: [] }, { key: 'expected_revision', type: 'text', value: '2' }], description: 'Upload a UTF-8 CSV with columns sku,min_quantity,price. Poll the returned run ID for validation results.' })),
      item('Get Import Status', req('GET', 'price-lists/:id/draft/imports/:import', { v: { id: '1', import: '00000000-0000-4000-8000-000000000001' } })),
      item('Apply Validated Import', req('POST', 'price-lists/:id/draft/imports/:import/apply', { v: { id: '1', import: '00000000-0000-4000-8000-000000000001' }, body: { expected_revision: 2 } })),
      item('Queue CSV Export', req('POST', 'price-lists/:id/draft/exports', { v: { id: '1' }, body: { expected_revision: 2 } })),
      item('Get Export Status', req('GET', 'price-lists/:id/draft/exports/:export', { v: { id: '1', export: '00000000-0000-4000-8000-000000000002' } })),
      item('Download CSV Export', req('GET', 'price-lists/:id/draft/exports/:export/download', { v: { id: '1', export: '00000000-0000-4000-8000-000000000002' } }))
    ], 'Versioned price list management. Send the current draft revision for draft writes and the list revision for history actions. Publish, rollback, and cancel require price_lists.publish. The issuing staff member can access CSV runs for 24 hours.'),
    folder('User Groups', [
      item('List User Groups', req('GET', 'user-groups', { query: [['search', '', true], ['isDefault', '', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '15', true]] })),
      item('Create User Group', req('POST', 'user-groups', { body: { name: 'VIP Customers', description: 'High-value repeat buyers' } })),
      item('Show User Group', req('GET', 'user-groups/:id', { v: { id: '1' } })),
      item('Update User Group', req('PUT', 'user-groups/:id', { v: { id: '1' }, body: { name: 'VIP Customers', description: 'High-value repeat buyers' } })),
      item('Delete User Group', req('DELETE', 'user-groups/:id', { v: { id: '1' }, description: 'Returns 409 while a price list references this group.' })),
      item('List Group Members', req('GET', 'user-groups/:id/members', { v: { id: '1' }, query: [['search', '', true], ['per_page', '15', true]] })),
      item('Add Group Members', req('POST', 'user-groups/:id/members', { v: { id: '1' }, body: { user_ids: [1, 2] } })),
      item('Remove Group Member', req('DELETE', 'user-groups/:id/members/:user', { v: { id: '1', user: '1' } }))
    ], 'Tenant customer groups. Membership is manual and restricted to customers of the tenant. Deletion is blocked while any price list references the group. Requires the corresponding user_groups permission.'),
    folder('Product Prices', [
      item('List Product Prices', req('GET', 'product-prices', { query: [['search', '', true], ['variantId', '', true], ['type', '', true], ['minQty', '', true], ['active', '', true], ['priceRange[]', '100', true], ['priceRange[]', '500', true], ['dateRange[]', '2026-08-01', true], ['dateRange[]', '2026-08-31', true], ['per_page', '15', true]] })),
      item('Create Product Price', req('POST', 'product-prices', { body: { variant_id: 1, type: '2', price: '199.99', min_quantity: 1, start_at: '2026-09-01 00:00:00', end_at: '' } })),
      item('Show Product Price', req('GET', 'product-prices/:product_price', { v: { product_price: '1' } })),
      item('Update Product Price', req('PUT', 'product-prices/:product_price', { v: { product_price: '1' }, body: { variant_id: 1, type: '2', price: '199.99', min_quantity: 1, start_at: '2026-09-01 00:00:00', end_at: '' } })),
      item('Delete Product Price', req('DELETE', 'product-prices/:product_price', { v: { product_price: '1' } }))
    ], 'Per-variant price tiers (Modules/Pricing). The tenant surface lists ONLY tenant-owned rows: vendor_id IS NULL is forced from auth context, never from the request. Guard auth:tenant-api; permissions pricing.product-prices.{show,create,update,destroy}. type int enum: 1=regular, 2=wholesale, 3=member. price is decimal(10,2) >= 0; min_quantity >= 1 is the tier threshold. start_at/end_at form a validity window (both nullable = always valid) — the `active` list filter tests that window, there is no is_active column; minQty matches rows whose min_quantity <= value. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Orders', [
      item('List Orders', req('GET', 'orders', { query: [['search', '', true], ['status', '', true], ['paymentStatus', '', true], ['shippingStatus', '', true], ['userId', '', true], ['currencyId', '', true], ['couponId', '', true], ['vendorId', '', true], ['vendor_id', '1', true], ['amountRange', '', true], ['dateRange', '', true]] })),
      item('Show Order', req('GET', 'orders/:id', { v: { id: '1' } })),
      item('Update Order Status', req('PUT', 'orders/:id/status', { v: { id: '1' }, body: { status: 'processing', comment: 'Picked and packed' } })),
      item('Cancel Order', req('POST', 'orders/:id/cancel', { v: { id: '1' }, body: { reason: 'Customer changed their mind' } })),
      item('Add Order Note', req('POST', 'orders/:id/notes', { v: { id: '1' }, body: { body: 'Customer requested delivery after 5pm.', is_internal: true } })),
      item('Export Orders', req('GET', 'orders/export', { query: [['search', '', true], ['status', '', true], ['paymentStatus', '', true], ['shippingStatus', '', true], ['userId', '', true], ['currencyId', '', true], ['couponId', '', true], ['vendorId', '', true], ['vendor_id', '1', true], ['amountRange', '', true], ['dateRange', '', true]] }))
    ], [
      'The tenant storefront order book (Modules/Order). Guard: tenant-api; permissions',
      'orders.show (list/show), orders.update_status, orders.cancel, orders.add_note, orders.export.',
      '',
      'status / paymentStatus / shippingStatus are STRING enums (not ints): status ∈ pending,',
      'confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded;',
      'paymentStatus ∈ pending, awaiting_confirmation, pending_approval, paid, failed, refunded,',
      'partial_refund; shippingStatus ∈ pending, processing, shipped, delivered, returned.',
      '',
      'Writes: PUT status takes a string enum value + optional comment (max 1000); the transition',
      'is state-machine-guarded (invalid transition → 422) and writes an order_status_history row.',
      'cancel moves the order to cancelled (any pre-delivered status) and releases reserved',
      'inventory/loyalty/wallet tenders; reason is read without a FormRequest. notes takes body',
      '(required, max 5000) + is_internal (boolean, defaults true) and returns 201.',
      '',
      'Filters (OrderFilter): search (order number, coupon code, customer name/email/phone),',
      'status, paymentStatus, shippingStatus, userId, currencyId, couponId, vendor_id / vendorId',
      '(orders owned by that vendor — matches orders.vendor_id directly, added 2026-09-05),',
      'amountRange[min,max], dateRange[from,to] — array-style pairs for the two ranges.',
      'Every order belongs to at most one vendor (checkout creates one order per vendor group);',
      'list and show eager-load vendor and the resource exposes vendor_id (NULL = tenant-owned',
      'products) plus an embedded vendor {id, name, slug} object.',
      'Pagination is FIXED at 15/page: the controller does not read per_page on this surface.',
      'Export accepts the same filters and returns { job_id } for the queued export job.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id is',
      'auto-merged from the authenticated tenant context — do NOT send it in the body.'
    ].join('\n')),
    folder('Payments', [
      item('List Payments', req('GET', 'payments', { query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['userId', '', true], ['paymentIntentId', '', true], ['provider', '', true], ['currencyId', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Payment', req('GET', 'payments/:payment', { v: { payment: '1' } })),
      item('Download Payment Proof', req('GET', 'payments/:payment/proof', { v: { payment: '1' } })),
      item('Approve Payment', req('POST', 'payments/:payment/approve', { v: { payment: '1' } })),
      item('Reject Payment', req('POST', 'payments/:payment/reject', { v: { payment: '1' }, body: { reason: 'Proof of transfer is illegible' } }))
    ], [
      'The tenant payment ledger (Modules/Payment). Guard: tenant-api; permissions payments.show',
      '(list/show) and payments.capture.confirm (approve/reject/proof), enforced in the controller',
      'constructor (no route-level permission middleware on these routes).',
      '',
      'status is a STRING enum: pending, awaiting_confirmation, pending_approval, paid, failed,',
      'refunded, partial_refund. provider is a STRING: cod, bank_transfer, paymob, system_credit.',
      '',
      'approve/reject are MANUAL-CAPTURE actions: they apply only to manual gateways (bank',
      'transfer / COD) whose status is awaiting_confirmation or pending_approval — an online',
      'gateway payment or any other status is refused. Approving an already-paid payment is an',
      'idempotent no-op; rejecting returns the payment to awaiting_confirmation, clears the',
      'uploaded proof, and records the required reason (max 1000) in metadata. approve takes NO',
      'body (empty rules). proof streams the bank-transfer proof file from the private disk —',
      'bytes only, never a public URL, and every access is logged with the approver id.',
      '',
      'Filters (PaymentFilter): search (provider, provider_transaction_id), status, orderId,',
      'userId (through the order), paymentIntentId, provider, currencyId, amountRange[min,max],',
      'dateRange[from,to], per_page (default 15).',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. The tenant is',
      'resolved from the authenticated admin record — never from a body field or header.'
    ].join('\n')),
    folder('Payment Gateways', [
      item('List Payment Gateways', req('GET', 'payment-gateways', { query: [['search', '', true], ['provider', '', true], ['isActive', '', true], ['per_page', '15', true]] })),
      item('Show Payment Gateway', req('GET', 'payment-gateways/:payment_gateway', { v: { payment_gateway: '1' } })),
      item('Create Payment Gateway', req('POST', 'payment-gateways', { body: { provider: 'bank_transfer', label: 'Bank transfer - CIB', is_active: '1', config: { account_name: 'Acme Store', account_number: '10002000300040', iban: 'EG38001900050000000435715342' }, sort_order: '0' } })),
      item('Update Payment Gateway', req('PUT', 'payment-gateways/:payment_gateway', { v: { payment_gateway: '1' }, body: { label: 'Bank transfer - CIB', is_active: '1', config: { account_name: 'Acme Store', account_number: '10002000300040', iban: 'EG38001900050000000435715342' }, sort_order: '0' } })),
      item('Delete Payment Gateway', req('DELETE', 'payment-gateways/:payment_gateway', { v: { payment_gateway: '1' } }))
    ], [
      'The tenant checkout configuration (Modules/Payment): which payment methods this store',
      'offers. Guard: tenant-api; permissions payment-gateways.show / .create / .update /',
      '.destroy, enforced in the controller constructor (the apiResource routes carry no',
      'permission middleware of their own).',
      '',
      'provider is a STRING enum and immutable after create (sending provider on update → 422):',
      'cod, bank_transfer, paymob. system_credit exists in the enum but is NOT selectable and',
      'fails validation. One gateway per provider per tenant — a duplicate provider → 422. An',
      'ACTIVE paymob gateway must carry config.api_key, config.integration_id and',
      'config.hmac_secret (422 otherwise); config is a flat map of string values, stored',
      'encrypted and returned masked. label is required (max 255); is_active boolean;',
      'sort_order nullable integer >= 0.',
      '',
      'List filters: search (label, provider), provider, isActive (true/false/1/0), per_page',
      '(default 15) — the controller only forwards those three filter keys to the filter class.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id is',
      'stamped by the service from resolved context — a body tenant_id is ignored, never honoured.'
    ].join('\n')),
    folder('Refunds', [
      item('List Refunds', req('GET', 'refunds', { query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['paymentId', '', true], ['per_page', '15', true]] })),
      item('Show Refund', req('GET', 'refunds/:refund', { v: { refund: '1' } })),
      item('Preview Refund', req('POST', 'orders/:order/refunds/preview', { v: { order: '1' }, body: { lines: [{ order_item_id: 1, quantity: 1 }], amount: '25.00' } })),
      item('Create Refund', req('POST', 'orders/:order/refunds', { v: { order: '1' }, body: { lines: [{ order_item_id: 1, quantity: 1 }], amount: '25.00', method: 'gateway', reason: 'Damaged in transit', idempotency_key: 'refund-order-1-001' } })),
      item('Settle Refund', req('POST', 'refunds/:refund/settle', { v: { refund: '1' }, body: { comment: 'Transferred manually via the bank portal' } })),
      item('Withdraw Refund', req('POST', 'refunds/:refund/withdraw', { v: { refund: '1' }, body: { reason: 'Customer cancelled the refund request' } }))
    ], [
      'Tenant-initiated refunds (Modules/Refund): preview, create, and manually settle or',
      'withdraw refunds for orders owned by the authenticated tenant. Guard: tenant-api;',
      'permissions refunds.show (list/show/preview), refunds.create (store), refunds.settle,',
      'refunds.withdraw — enforced in the controller constructor.',
      '',
      'status is an INT enum: 1=pending, 2=manual_pending, 3=succeeded, 4=failed (destination:',
      '1=original payment, 2=wallet/store credit).',
      '',
      'Writes: amount is a decimal STRING greater than zero, max 2 decimal places (regex',
      'validated). lines[] is required (min 1): each line has order_item_id (required, distinct)',
      'and optional quantity (int >= 1). method ∈ gateway (original payment) | wallet (store',
      'credit — Wallet is not built; returns a clean 503, never a silent fallback).',
      'idempotency_key (max 191) deduplicates retries: the same tenant-scoped key returns the',
      'original refund legs instead of allocating again. Create returns 201 with the collection',
      'of refund legs (a multi-vendor order splits into one leg per vendor). settle and withdraw',
      'act ONLY on manual_pending refunds under a row lock (settle → succeeded; withdraw →',
      'failed with failure_reason); any other status is an invalid transition.',
      '',
      'Filters (RefundFilter): search (provider_refund_id / reason / failure_reason + related',
      'order_number / payment transaction id / tenant name), status, orderId, paymentId,',
      'per_page (default 15).',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. The order is',
      'resolved from the nested route param and tenant context — order_id/tenant_id never come',
      'from the body.'
    ].join('\n')),
    folder('Invoices', [
      item('List Invoices', req('GET', 'invoices', { query: [['search', '', true], ['status', '', true], ['invoiceableType', '', true], ['issuedAtRange', '', true], ['per_page', '15', true]] })),
      item('Show Invoice', req('GET', 'invoices/:invoice', { v: { invoice: '1' } })),
      item('Cancel Invoice', req('POST', 'invoices/:invoice/cancel', { v: { invoice: '1' }, body: { reason: 'Duplicate order' } })),
      item('Download Invoice PDF', req('GET', 'invoices/:invoice/pdf', { v: { invoice: '1' } })),
      item('Export Invoices', req('GET', 'invoices/export', { query: [['search', '', true]] })),
      item('List Credit Notes', req('GET', 'credit-notes', { query: [['search', '', true], ['invoiceId', '', true], ['per_page', '15', true]] })),
      item('Show Credit Note', req('GET', 'credit-notes/:creditNote', { v: { creditNote: '1' } })),
      item('Download Credit Note PDF', req('GET', 'credit-notes/:creditNote/pdf', { v: { creditNote: '1' } })),
      item('Get Invoice Settings', req('GET', 'invoice-settings')),
      item('Update Invoice Settings', req('PUT', 'invoice-settings', { body: { is_enabled: true, numbering_reset: 3, due_days: 30, legal_name: '', tax_registration_number: '', billing_address: { address_line_1: '', city: '', country: '' }, footer_terms: '', logo_path: '' } }))
    ], [
      "Invoices are auto-issued (never created via API) when an order's payment captures",
      '(Modules/Invoice, queued listener on Payment\\Events\\PaymentSucceeded) — transcribing the',
      "order's already-frozen totals verbatim; Invoice never recomputes pricing or tax. Guard:",
      'tenant-api; permissions invoices.show (list/show/pdf), invoices.cancel, invoices.export,',
      'credit-notes.show, invoice-settings.manage.',
      '',
      'status is an INT enum: 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled, 6=credited,',
      '7=partially_credited. invoice_number/credit_note_number are gapless per',
      '(tenant_id, series, period) — series is `standard` for invoices, `credit_note` for credit',
      'notes; the sequence is row-locked per tenant so one tenant\'s issuance never blocks another\'s.',
      '',
      'Cancel: only while status is draft or issued (422 once paid/credited) — reason (required,',
      'max 1000). An issued invoice is otherwise immutable: no endpoint mutates its lines, totals,',
      'tax rate, or snapshots.',
      '',
      'PDF endpoints (both invoices and credit notes): 200 + streamed file once rendering finishes,',
      'otherwise 202 {status: "pending"} — rendering is queued (barryvdh/laravel-dompdf) and never',
      're-issues or re-numbers the document on retry.',
      '',
      'Credit notes: exactly ONE per settled refund (Refund\\Events\\RefundSucceeded), carrying that',
      "refund's per-line amount/tax_amount split verbatim (never recomputed); a second settlement",
      'attempt for the same refund is idempotent, not a duplicate document.',
      '',
      'Invoice Settings: one row per tenant, auto-created with defaults on first GET.',
      'numbering_reset is an INT enum: 1=never, 2=yearly, 3=monthly — drives the sequence\'s',
      '`period` component. legal_name/tax_registration_number/billing_address/footer_terms/',
      'logo_path feed the frozen issuer_snapshot on the NEXT invoice issued (never retroactive).',
      '',
      'Export dispatches a queued CSV export (ExportInvoicesJob) and returns a tracking id.',
      '',
      'Filters (InvoiceFilter): status, invoiceableType, issuedAtRange (2-element date array),',
      'per_page (default 15). CreditNoteFilter: invoiceId, date range, per_page.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Returns (RMA)', [
      item('List Returns', req('GET', 'returns', { query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['userId', '', true], ['refundMethod', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Return', req('GET', 'returns/:return', { v: { return: '1' } })),
      item('Update Return Notes', req('PUT', 'returns/:return', { v: { return: '1' }, body: { notes: 'Customer agreed to a partial refund' } })),
      item('Approve Return', req('POST', 'returns/:return/approve', { v: { return: '1' }, body: { comment: 'Within the return window' } })),
      item('Reject Return', req('POST', 'returns/:return/reject', { v: { return: '1' }, body: { reason: 'Return window expired' } })),
      item('Mark Return Received', req('POST', 'returns/:return/mark-received', { v: { return: '1' }, body: { items: [{ return_item_id: 1, quantity_received: 1, condition: '1', restock: true }] } })),
      item('Restock Return', req('POST', 'returns/:return/restock', { v: { return: '1' } })),
      item('Refund Return', req('POST', 'returns/:return/refund', { v: { return: '1' }, body: { method: '1' } }))
    ], [
      'The tenant admin owns the return lifecycle (Modules/OrderReturn, REQ-053-002) — a vendor',
      'inspection is advice; this surface decides. Guard: tenant-api; permissions returns.show,',
      'returns.update, returns.approve, returns.reject, returns.mark_received, returns.restock,',
      'returns.refund (declared on both the routes and the controller constructor).',
      '',
      'status is an INT enum with a fixed transition table: 1=pending → 2=approved | 3=rejected;',
      '2=approved → 4=received; 4=received → 5=restocked | 6=refunded | 7=exchanged;',
      '5=restocked → 6=refunded; 3/6/7 are terminal.',
      '',
      'Writes: PUT returns/{return} updates internal notes ONLY (max 2000) — sending status is',
      'prohibited (422); the lifecycle moves only through the action endpoints. reject requires',
      'reason (max 1000, persisted separately as rejection_reason). mark-received records the',
      'per-line inspection: items[] with return_item_id (required, distinct), quantity_received',
      '(int >= 0 — zero is a legal result and keeps that line out of the refund), condition INT',
      'enum 1=new, 2=good, 3=damaged, 4=unusable, and optional restock boolean (only new/good',
      'condition may restock). restock is idempotent — repeats are no-ops. refund takes method',
      'INT enum 1=original payment, 2=store credit, 3=exchange; amount is prohibited (422) —',
      'the figure always comes from Refund refundable-balance computation; store credit (2)',
      'returns 503 while Wallet is unbuilt.',
      '',
      'Filters (ReturnRequestFilter): search (return_number, reason, notes), status, orderId,',
      'userId, refundMethod (1=original_payment, 2=store_credit, 3=exchange),',
      'dateRange[from,to], per_page (default 15).',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id',
      'comes from the authenticated claim — never the body.'
    ].join('\n')),
    folder('Commissions', [
      item('List Commissions', req('GET', 'commissions', { query: [['search', '', true], ['orderId', '', true], ['orderItemId', '', true], ['vendorId', '', true], ['currencyId', '', true], ['status', '', true], ['resolutionSource', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Commission', req('GET', 'commissions/:commission', { v: { commission: '1' } })),
      item('Commission Preview', req('GET', 'commissions/preview', { query: [['vendor_id', '1', false], ['product_id', '', true], ['category_id', '', true], ['amount', '150.00', false], ['tax_amount', '', true], ['quantity', '1', true], ['currency_id', '1', true], ['shipping_share', '', true]] })),
      item('Capture Commission', req('POST', 'commissions/capture', { body: { order_id: '501' } })),
      item('Export Commissions', req('POST', 'commissions/export', { body: { vendor_id: '1', currency_id: '1', from: '2026-08-01', to: '2026-08-31' } }))
    ], 'Tenant commission ledger (Modules/Commission). Guard tenant-api; permissions: commission.show (list/show/preview/export), commission.manage (capture). List filters read by OrderItemCommissionFilter (camelCase): orderId, orderItemId, vendorId, currencyId, status, resolutionSource, amountRange[], dateRange[] + per_page. Preview validates vendor_id + amount (2-dp string) as required, product_id/category_id/tax_amount/quantity/currency_id/shipping_share optional. Capture records commissions for one already-confirmed order (422 if already captured); export dispatches a queued vendor-statement job and returns 202. status int enum (CommissionStatus): 1=pending, 2=available, 3=settled, 4=reversed; resolutionSource string enum: product_rule|category_rule|vendor_rule|tenant_rule|vendor_contract|platform_default|config_default. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Commission Rules', [
      item('List Commission Rules', req('GET', 'commission-rules', { query: [['search', '', true], ['status', '', true], ['vendorId', '', true], ['categoryId', '', true], ['productId', '', true], ['type', '', true], ['priority', '', true], ['scope', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Create Commission Rule', req('POST', 'commission-rules', { body: { vendor_id: null, product_id: null, category_id: null, type: 'percentage', value: '10.00', priority: '100', status: 'active' } })),
      item('Show Commission Rule', req('GET', 'commission-rules/:commission_rule', { v: { commission_rule: '1' } })),
      item('Update Commission Rule', req('PUT', 'commission-rules/:commission_rule', { v: { commission_rule: '1' }, body: { type: 'fixed', value: '2.50', priority: '150', status: 'inactive' } })),
      item('Delete Commission Rule', req('DELETE', 'commission-rules/:commission_rule', { v: { commission_rule: '1' } })),
      item('Activate Commission Rule', req('POST', 'commission-rules/:rule/activate', { v: { rule: '1' } })),
      item('Deactivate Commission Rule', req('POST', 'commission-rules/:rule/deactivate', { v: { rule: '1' } }))
    ], 'CRUD + activate/deactivate for this tenant\'s commission rules. Guard tenant-api; permission commission.manage on EVERY route (including reads). type is the STRING enum CommissionRuleType: percentage|fixed (not an int). status is the STRING enum CommissionRuleStatus: active|inactive. value must be a non-negative 2-dp money string; priority is int >= 0. At most ONE scope column may be set (vendor_id OR product_id OR category_id) — or none for a tenant-wide rule; the service also rejects scope references outside the current tenant. List filters (CommissionRuleFilter, camelCase): search, status, vendorId, categoryId, productId, type, priority, scope (product|category|vendor|tenant), amountRange[], dateRange[] + per_page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Commission Adjustments', [
      item('List Commission Adjustments', req('GET', 'commission-adjustments', { query: [['search', '', true], ['vendorId', '', true], ['orderId', '', true], ['orderItemId', '', true], ['refundId', '', true], ['orderItemCommissionId', '', true], ['currencyId', '', true], ['type', '', true], ['actorType', '', true], ['actorId', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Create Commission Adjustment', req('POST', 'commission-adjustments', { body: { idempotency_key: 'tenant-correction-001', vendor_id: '1', currency_id: '1', amount: '-25.00', type: '3', reason: 'Pricing error correction for August statement', order_id: null, order_item_id: null, order_item_commission_id: null, metadata: {} } }))
    ], 'Manual adjustments against a vendor commission balance. Guard tenant-api; permissions: commission.show (list), commission.adjust (create). StoreCommissionAdjustmentRequest: vendor_id, currency_id, amount (signed 2-dp string, non-zero), type required; type int enum (CommissionAdjustmentType): 1=refund, 2=return — both SYSTEM-ONLY, a manual request with them gets 422 — 3=correction, 4=goodwill, 5=manual; reason is REQUIRED for types 3/4/5; order_id, order_item_id, order_item_commission_id, metadata (array) optional. Filters (CommissionAdjustmentFilter, camelCase): search, vendorId, orderId, orderItemId, refundId, orderItemCommissionId, currencyId, type, actorType, actorId, amountRange[], dateRange[] + per_page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Wallet / Accounts', [
      item('List Wallet Accounts', req('GET', 'wallet/accounts', { query: [['currency_id', '', true], ['status', '', true], ['search', '', true], ['page', '1', true], ['per_page', '15', true]] })),
      item('Show Wallet Account', req('GET', 'wallet/accounts/:account', { v: { account: '{{walletAccountId}}' } })),
      item('Account Ledger', req('GET', 'wallet/accounts/:account/ledger', { v: { account: '{{walletAccountId}}' }, query: [['entry_type', '', true], ['date_from', '', true], ['date_to', '', true], ['page', '1', true], ['per_page', '15', true]] })),
      item('Freeze Account', req('POST', 'wallet/accounts/:account/freeze', { v: { account: '{{walletAccountId}}' }, body: { reason_code: 'suspected_account_compromise', note: 'Frozen pending fraud review' } })),
      item('Unfreeze Account', req('POST', 'wallet/accounts/:account/unfreeze', { v: { account: '{{walletAccountId}}' }, body: { reason_code: 'fraud_review_cleared', note: 'Review complete, no action needed' } })),
      item('Begin Closing', req('POST', 'wallet/accounts/:account/begin-closing', { v: { account: '{{walletAccountId}}' }, body: { reason_code: 'account_closure_requested', note: 'User requested account closure' } })),
      item('Close Account', req('POST', 'wallet/accounts/:account/close', { v: { account: '{{walletAccountId}}' }, body: { reason_code: 'account_closure_requested', note: 'Zero-balance closure' } }))
    ], 'Customer store-credit accounts for this tenant (Modules/Wallet, T055). Guard tenant-api; each route carries one exact tenantPermission key: wallet.accounts.show (list/show), wallet.ledger.show (ledger), wallet.accounts.freeze / .unfreeze, wallet.accounts.close (begin-closing AND close). {account} is the UUID public_id — define {{walletAccountId}} in the environment. Lists do NOT use eloquentfilter: controllers read snake_case query keys directly — accounts: currency_id, status, search, page, per_page (1..100); ledger: entry_type, date_from, date_to, page, per_page. status int enum (WalletAccountStatus): 1=active, 2=frozen, 3=closing, 4=closed; entry_type int enum (WalletLedgerEntryType): 1=refund_credit, 2=refund_restoration_credit, 3=goodwill_credit, 4=manual_credit, 5=manual_debit, 6=checkout_debit, 7=reversal_credit, 8=reversal_debit, 9=correction_credit, 10=correction_debit, 11=migration_credit, 12=migration_debit, 13=recovery_offset_debit. Lifecycle writes take WalletAccountStatusRequest: reason_code (required, max 64) + note (nullable, max 2000); begin-closing must precede close and close requires a zero balance. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Wallet / Adjustments', [
      item('Create Adjustment', req('POST', 'wallet/accounts/:account/adjustments', { v: { account: '{{walletAccountId}}' }, headers: [{ key: 'Idempotency-Key', value: '{{$guid}}' }], body: { direction: '1', amount: '25.00', reason_code: 'goodwill', note: 'Goodwill credit for delayed order #501' } })),
      item('List Adjustments', req('GET', 'wallet/adjustments', { query: [['search', '', true], ['status', '', true], ['direction', '', true], ['page', '1', true], ['per_page', '15', true]] })),
      item('Approve Adjustment', req('POST', 'wallet/adjustments/:adjustment/approve', { v: { adjustment: '{{walletAdjustmentId}}' }, body: { decision_note: 'Verified against support ticket #77' } })),
      item('Reject Adjustment', req('POST', 'wallet/adjustments/:adjustment/reject', { v: { adjustment: '{{walletAdjustmentId}}' }, body: { decision_note: 'Duplicate of an already-posted adjustment' } }))
    ], 'Maker-checker wallet adjustments (T104 / US4). Guard tenant-api; permissions: wallet.adjustments.request (create), wallet.adjustments.approve (list + approve), wallet.adjustments.reject (reject). StoreWalletAdjustmentRequest: direction int enum (WalletAdjustmentDirection): 1=credit, 2=debit; amount is a POSITIVE 2-dp money string; reason_code (max 64); note is REQUIRED here (max 2000). The create request REQUIRES an Idempotency-Key request header — it 422s without one (pre-filled above). Approve/reject take decision_note (required, max 2000) and 422 if the decider is also the requester (self-approval forbidden). status int enum (WalletAdjustmentStatus): 1=pending, 2=approved, 3=posted, 4=rejected, 5=expired, 6=failed; the list endpoint reads snake_case keys directly: status, direction, page, per_page. {account} and {adjustment} are UUID public_ids. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Wallet / Reconciliation', [
      item('Wallet Liability', req('GET', 'wallet/liability')),
      item('List Reconciliation Cases', req('GET', 'wallet/reconciliation-cases', { query: [['search', '', true], ['status', '', true], ['severity', '', true], ['case_type', '', true], ['page', '1', true], ['per_page', '15', true]] })),
      item('Show Reconciliation Case', req('GET', 'wallet/reconciliation-cases/:case', { v: { case: '{{walletCaseId}}' } })),
      item('Resolve Reconciliation Case', req('POST', 'wallet/reconciliation-cases/:case/resolve', { v: { case: '{{walletCaseId}}' }, body: { resolution_note: 'Drift explained by an in-flight hold expiry; no correction needed' } }))
    ], 'Liability snapshot and reconciliation cases (T127 / US6). Guard tenant-api; permissions: wallet.liability.show, wallet.reconciliation.show (list/show), wallet.reconciliation.resolve (resolve). Liability takes no filters — it returns live per-currency rows (posted, held, available, active accounts, open cases, as_of). Cases list reads snake_case query keys directly: status, severity, case_type, page, per_page — status int enum (WalletReconciliationStatus): 1=open, 2=investigating, 3=resolved, 4=dismissed; severity: 1=low, 2=medium, 3=high, 4=critical; case_type (WalletReconciliationCaseType): 1=balance_drift, 2=held_balance_drift, 3=stale_hold, 4=capture_mismatch, 5=order_allocation_mismatch, 6=refund_restoration_mismatch, 7=tenant_currency_mismatch, 8=idempotency_conflict, 9=negative_recovery, 10=integration_failure. resolve takes resolution_note (required string); {case} is a UUID public_id. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Wallet / Exports', [
      item('Request Export', req('POST', 'wallet/exports', { body: { export_type: 'ledger', filters: {} } })),
      item('Show Export', req('GET', 'wallet/exports/:export', { v: { export: '{{walletExportId}}' } })),
      item('Download Export', req('GET', 'wallet/exports/:export/download', { v: { export: '{{walletExportId}}' } }))
    ], 'Async CSV exports of wallet data (T132). Guard tenant-api; permission wallet.exports.create on all three routes. POST /wallet/exports takes export_type in: ledger|accounts plus an optional filters array (stored verbatim — the generator currently exports the full tenant set, bounded by wallet.export_row_limit) and returns 202 with the queued export. GET /wallet/exports/{export} polls status (WalletExportStatus): 1=queued, 2=processing, 3=completed, 4=failed, 5=expired; GET .../download streams the CSV once completed, with download rights re-checked server-side and a checksum recorded on the export row. {export} is a UUID public_id; CSV cells are spreadsheet-formula-injection neutralized. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Webhooks', [
      item('List Webhooks', req('GET', 'webhooks', { query: [['search', '', true], ['isActive', '', true], ['event', '', true], ['blocked', '', true], ['disabled', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Create Webhook', req('POST', 'webhooks', { body: { url: 'https://example.com/webhooks/orders', events: ['order.placed', 'order.confirmed', 'order.delivered'], is_active: '1' } })),
      item('Show Webhook', req('GET', 'webhooks/:webhook', { v: { webhook: '1' } })),
      item('Update Webhook', req('PUT', 'webhooks/:webhook', { v: { webhook: '1' }, body: { url: 'https://example.com/webhooks/orders', events: ['order.placed', 'payment.succeeded'], is_active: '1' } })),
      item('Delete Webhook', req('DELETE', 'webhooks/:webhook', { v: { webhook: '1' } })),
      item('Rotate Secret', req('POST', 'webhooks/:webhook/rotate-secret', { v: { webhook: '1' } })),
      item('Test Webhook', req('POST', 'webhooks/:webhook/test', { v: { webhook: '1' } }))
    ], 'Outbound webhook subscriptions owned by this tenant (Modules/Webhook). Guard tenant-api; permissions: webhooks.show, webhooks.create, webhooks.update (update + rotate-secret), webhooks.destroy, webhooks.test. StoreWebhookRequest: url (required, https only, max 2048, additionally SSRF-validated — loopback/private/reserved targets are rejected with 422), events (array, min 1, distinct, values from the subscribable catalog), is_active (0|1). tenant_id, secret, blocked_at and failure_started_at are PROHIBITED in the body (422 if sent) — tenant identity comes from the JWT and the signing secret is server-generated. The plaintext secret is returned exactly once, by create and by rotate-secret (plain 200). Subscribable events: order.placed, order.confirmed, order.status_changed, order.cancelled, order.delivered, payment.succeeded, payment.failed, payment.refunded, shipment.dispatched, shipment.delivered, shipment.status_changed, inventory.low_stock, review.published, return.approved, return.refunded, user.registered. List filters (TenantWebhookFilter, camelCase): search (url), isActive, event (JSON-contains), blocked, disabled, dateRange[] + per_page. Test queues a webhook.test delivery (202). Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Webhook Deliveries', [
      item('List Deliveries', req('GET', 'webhooks/:webhook/deliveries', { v: { webhook: '1' }, query: [['search', '', true], ['status', '', true], ['eventType', '', true], ['deliveryId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Delivery', req('GET', 'webhooks/:webhook/deliveries/:delivery', { v: { webhook: '1', delivery: '{{webhookDeliveryId}}' } })),
      item('Retry Delivery', req('POST', 'webhooks/:webhook/deliveries/:delivery/retry', { v: { webhook: '1', delivery: '{{webhookDeliveryId}}' } }))
    ], 'Delivery audit trail nested under a tenant-owned webhook. Guard tenant-api; permissions: webhook-deliveries.show (list/show), webhook-deliveries.retry. {webhook} is the numeric id; {delivery} is the UUID public_id (define {{webhookDeliveryId}} in the environment); a wrong-tenant webhook id 404s before the delivery is even looked up. status int enum (TenantWebhookDeliveryStatus): 1=pending, 2=delivered, 3=failed, 4=exhausted, 5=cancelled — the filter also accepts the uppercase name (e.g. FAILED) and maps it to the int. List filters (TenantWebhookDeliveryFilter, camelCase): search (event_type), status, eventType, deliveryId, dateRange[] + per_page. Retry re-queues the delivery (202) only when its status is FAILED, EXHAUSTED or DELIVERED and the parent webhook is still deliverable (active, not blocked/disabled); otherwise 404. Automatic retries back off over 60s/5m/30m/2h/12h (max 6 attempts). Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'),
    folder('Settlements (tenant finance)', [
      item('List Settlements', req('GET', 'settlements', { query: [['search', '', true], ['status', '', true], ['vendorId', '', true], ['currencyId', '', true], ['settlementNumber', '', true], ['periodFrom', '', true], ['periodTo', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Settlement', req('GET', 'settlements/:settlement', { v: { settlement: '1' } })),
      item('Generate Settlements', req('POST', 'settlements/generate', { body: { vendor_id: '1', currency_id: '1', from: '2026-07-01', to: '2026-07-31' } })),
      item('Approve Settlement', req('POST', 'settlements/:settlement/approve', { v: { settlement: '1' }, body: { vendor_payout_account_id: '1', note: '' } })),
      item('Adjust Settlement', req('POST', 'settlements/:settlement/adjust', { v: { settlement: '1' }, body: { idempotency_key: 'settlement-correction-001', amount: '-25.50', reason: 'Correction for returned order #1042' } })),
      item('Dispute Settlement', req('POST', 'settlements/:settlement/dispute', { v: { settlement: '1' }, body: { reason: 'Commission line does not match the agreed rate' } })),
      item('Resolve Dispute', req('POST', 'settlements/:settlement/resolve-dispute', { v: { settlement: '1' } })),
      item('Export Settlements', req('POST', 'settlements/export', { body: { vendor_id: '1', currency_id: '1', from: '2026-07-01', to: '2026-07-31' } }))
    ], [
      'Vendor settlement statements for the authenticated tenant (Modules/SettlementPayout).',
      'Guard tenant-api. Permissions: settlements.{show,create,approve,dispute,resolve-dispute,adjust,export}.',
      '',
      'status int enum (SettlementStatus): 1=generating, 2=closed, 3=approved, 4=payout_pending,',
      '5=paid, 6=disputed, 7=failed. closed/approved/payout_pending/paid statements have immutable',
      'lines; a dispute resolves back to closed. Lists order by period_end desc, eager-load lines;',
      'show also loads payouts.',
      '',
      'generate: vendor_id + currency_id + from/to dates (to strictly after from, else 422). The window',
      'is snapped to the vendor\'s configured cadence; a period with no activity returns a 200 message,',
      'not a 201 resource. approve: vendor_payout_account_id (the vendor\'s account paid out to) is',
      'required — approving creates a manual Payout (201, PayoutResource). adjust: a late correction',
      'NEVER rewrites a closed statement — it lands as an adjustment line in a future period',
      '(BR-SP-005); amount is a signed 2-dp money string that must not be 0.00. dispute/resolve-dispute:',
      'reason (min 3 chars) required to dispute; resolve takes no body. export: 202, dispatches',
      'ExportSettlementStatementJob (queue: exports) for the same vendor/currency/date window.',
      '',
      'Filters (SettlementFilter): search (tenant name/code), status, vendorId, currencyId,',
      'settlementNumber, periodFrom / periodTo (period bounds), dateRange[2] (created_at), per_page.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id comes',
      'from the authenticated tenant context — never send it in the body.'
    ].join('\n')),
    folder('Payouts (tenant finance)', [
      item('List Payouts', req('GET', 'payouts', { query: [['search', '', true], ['status', '', true], ['vendorId', '', true], ['settlementId', '', true], ['currencyId', '', true], ['payoutNumber', '', true], ['transferReference', '', true], ['staleProcessing', '24', true], ['paidMissingEvidence', '1', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Payout', req('GET', 'payouts/:payout', { v: { payout: '1' } })),
      item('Process Payout', req('POST', 'payouts/:payout/process', { v: { payout: '1' } })),
      item('Mark Payout Paid', req('POST', 'payouts/:payout/paid', { v: { payout: '1' }, body: { provider: 'manual_bank_transfer', transfer_reference: 'TRF-2026-0814-0001', transferred_at: '2026-08-14 12:30:00', proof_reference: '', note: '' } })),
      item('Hold Payout', req('POST', 'payouts/:payout/hold', { v: { payout: '1' }, body: { reason: 'Awaiting dispute resolution on settlement #12' } })),
      item('Release Payout', req('POST', 'payouts/:payout/release', { v: { payout: '1' } })),
      item('Cancel Payout', req('POST', 'payouts/:payout/cancel', { v: { payout: '1' }, body: { reason: '' } })),
      item('Retry Payout', req('POST', 'payouts/:payout/retry', { v: { payout: '1' } })),
      item('Fail Payout', req('POST', 'payouts/:payout/fail', { v: { payout: '1' }, body: { failure_code: 'BANK_REJECTED', failure_reason: '' } }))
    ], [
      'Manual vendor payout lifecycle driven by tenant finance admins (Modules/SettlementPayout).',
      'Guard tenant-api. Permissions: payouts.show, payouts.update (process/paid/fail/hold/release/',
      'cancel), payouts.retry.',
      '',
      'status int enum (PayoutStatus): 1=pending, 2=processing, 3=held, 4=paid, 5=failed, 6=cancelled.',
      'Allowed transitions: pending -> processing|held|cancelled; processing -> paid|failed;',
      'held -> pending (release)|cancelled; failed -> pending (retry). paid and cancelled are terminal;',
      'invalid transitions are rejected (422). Every transition appends an append-only PayoutEvent',
      '(eager-loaded as events; settlement is loaded alongside).',
      '',
      'paid requires transfer evidence: provider (free string, max 64, e.g. manual_bank_transfer),',
      'transfer_reference (unique per payout), transferred_at date; proof_reference/note optional.',
      'hold REQUIRES reason (min 3). cancel/fail bodies are optional: reason / failure_code +',
      'failure_reason. process, release, retry take no body. All lifecycle posts return the updated',
      'PayoutResource.',
      '',
      'Filters (PayoutFilter): search (provider/provider_reference), status, vendorId, settlementId,',
      'currencyId, payoutNumber, transferReference, staleProcessing (hours; payouts stuck in',
      'processing longer than N hours — surfaced for human reconciliation, REQ-058-018),',
      'paidMissingEvidence=1 (paid payouts missing transfer_reference), amountRange[2], dateRange[2],',
      'per_page.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Settlement Settings (tenant finance)', [
      item('Get Settlement Settings', req('GET', 'settlement-settings', { query: [['vendorId', '', true], ['currencyId', '', true], ['cadence', '', true], ['isEnabled', '', true], ['per_page', '15', true]] })),
      item('Vendor Settlement Settings', req('GET', 'settlement-settings/:vendorId', { v: { vendorId: '1' } })),
      item('Update Settlement Settings', req('PUT', 'settlement-settings', { body: { vendor_id: '1', currency_id: '1', cadence: '3', timezone: 'Africa/Cairo', closing_day: '28', payout_delay_days: '7', minimum_payout_amount: '100.00', is_enabled: '1' } }))
    ], [
      'Per tenant-vendor settlement schedule configuration (Modules/SettlementPayout): how often a',
      'statement closes and when payouts are released. Guard tenant-api. Permissions:',
      'settlement-settings.show / settlement-settings.update.',
      '',
      'cadence int enum (SettlementCadence): 1=weekly (closing_day is a weekday 1=Mon..7=Sun),',
      '2=biweekly, 3=monthly (closing_day is a month day 1..28), 4=manual (generated on demand, no',
      'scheduler).',
      '',
      'PUT upsert requires vendor_id + currency_id + cadence + timezone (max 64, e.g. Africa/Cairo);',
      'optional closing_day (1-31), payout_delay_days (0-365), minimum_payout_amount (unsigned 2-dp',
      'money string), is_enabled (0|1). The vendor must be approved on the tenant (tenant_vendors),',
      'otherwise the upsert is refused. GET / lists the tenant\'s settings (ordered by updated_at',
      'desc); GET /{vendorId} returns one vendor\'s row or 404.',
      '',
      'Filters (TenantVendorSettlementSettingFilter): vendorId, currencyId, cadence, isEnabled,',
      'per_page.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id comes',
      'from the authenticated tenant context — never send it in the body.'
    ].join('\n')),
    folder('Reports (tenant)', [
      item('Get Banner Performance', req('GET', 'reports/banner-performance', {
        query: [['from', '', true], ['to', '', true], ['page', '1', false]],
        description: 'Requires reports.show. Dates are inclusive UTC impression dates. Omit both dates to use the last 30 calendar days including today. Returns counts and CTR by placement and banner with the signed-in tenant scope.',
      })),
      item('Run Report', req('GET', 'reports/:type', { v: { type: 'revenue' }, query: [['period', 'monthly', true], ['from', '2026-07-01', true], ['to', '2026-07-31', true]] })),
      item('Run Profit Report', req('GET', 'reports/:type', { v: { type: 'profit' }, query: [['period', 'monthly', true], ['from', '2026-07-01', true], ['to', '2026-07-31', true]] })),
      item('Run Refunds Report', req('GET', 'reports/:type', { v: { type: 'refunds' }, query: [['period', 'monthly', true], ['from', '2026-07-01', true], ['to', '2026-07-31', true]] })),
      item('Export Report', req('POST', 'reports/:type/export', { v: { type: 'revenue' }, body: { period: 'monthly', from: '2026-07-01', to: '2026-07-31' } })),
      item('Export Job Status', req('GET', 'reports/exports/:jobId', { v: { jobId: '{{$guid}}' } })),
      item('Download Private Report Export', req('GET', 'reports/exports/:jobId/download', { v: { jobId: '{{$guid}}' } }))
    ], [
      'Snapshot-based commerce reporting for the authenticated tenant (Modules/Reports).',
      'Guard tenant-api. Permissions: reports.show (run), reports.export (export). The status',
      'endpoint needs only auth:tenant-api — no permission key.',
      '',
      '{type} path segment is one of: revenue, orders, inventory, coupons, payments, shipping,',
      'products, users, refunds, profit.',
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
      'Period params (read on both run and export): period daily|weekly|monthly (default daily),',
      'from / to as YYYY-MM-DD (to defaults to from; from must be <= to, else 422).',
      '',
      'GET /{type} serves PRE-COMPUTED snapshots (commerce_report_snapshots), not live queries:',
      'when no snapshot exists for the exact window the response is still 200 with',
      'available:false, reason:not_yet_available. POST /{type}/export queues ExportTenantReportJob',
      '(queue: exports) and returns {job_id} (uuid). Poll GET /reports/exports/{jobId}: status',
      'queued -> processing -> ready (with download_url + expires_at) or failed. Status is cached',
      'for 24h and bound to the requesting actor — another admin\'s job id returns 404.',
      '',
      'Tenant-scoped endpoint: the tenant id is taken from the authenticated context for every',
      'read/export. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Audit Logs (tenant)', [
      item('List Audit Logs', req('GET', 'audit-logs', { query: [['search', '', true], ['event', '', true], ['subjectType', '', true], ['subjectId', '', true], ['causerType', '', true], ['causerId', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Show Audit Log', req('GET', 'audit-logs/:id', { v: { id: '1' } })),
      item('Export Audit Logs', req('GET', 'audit-logs/export', { query: [['search', '', true], ['event', '', true], ['subjectType', '', true], ['subjectId', '', true], ['causerType', '', true], ['causerId', '', true], ['dateRange', '', true]] }))
    ], [
      'Read-only audit trail of activity performed inside the tenant (Modules/AuditLog, backed by',
      'spatie/laravel-activity). Records carry subject/causer relations and are ordered by',
      'created_at desc. Guard tenant-api. Permissions: audit-logs.show, audit-logs.export.',
      '',
      'event is a free-text string (created / updated / deleted plus domain events such as',
      'settlement.approved) — not an int enum. subjectType / causerType are morph class names',
      '(e.g. Modules\\Product\\App\\Models\\Product, Modules\\TenantAdmin\\App\\Models\\TenantAdmin).',
      '',
      'Export is a synchronous GET that applies the same filters and returns up to 10,000 rows as',
      'JSON (no queued job, no file).',
      '',
      'Filters (AuditLogFilter): search (description/log_name/event/subject_type), event,',
      'subjectType, subjectId, causerType, causerId, dateRange[2] (created_at), per_page. A',
      'tenant_id query param is stripped and never honoured — scoping always uses the',
      'authenticated tenant context.',
      '',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Users / Import-Export Jobs (tenant)', [
      item('User Export Job Status', req('GET', 'users/export/:job/status', { v: { job: '{{$guid}}' } })),
      item('Download User Export', req('GET', 'users/export/:job/download', { v: { job: '{{$guid}}' } })),
      item('Import Validation Job Status', req('GET', 'users/import/validate/:job/status', { v: { job: '{{$guid}}' } }))
    ], [
      'Polling endpoints for the tenant\'s queued user export/import jobs (Modules/User, PERF-001).',
      ':job is the job public id returned by POST users/export or POST users/import/validate.',
      'Guard tenant-api. Permissions: users.export (export status/download), users.import',
      '(import validation status).',
      '',
      'Status payload: job_id, status, requested_at, completed_at. status is the enum NAME string:',
      'QUEUED / PROCESSING / COMPLETED / FAILED / EXPIRED. A completed export adds expires_at +',
      'row_count; a completed import dry-run adds a preview stats snapshot; FAILED adds the error',
      'message.',
      '',
      'Download streams the generated xlsx from storage — only when the job is COMPLETED and not',
      'yet expired; otherwise an error payload (404) comes back.',
      '',
      'Jobs are owner-bound (guard + auth id) and exports are force-scoped to the authenticated',
      'tenant: another admin\'s job id returns not-found, never its data. Tenant-scoped endpoint.',
      'Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipping / Zones', [
      item('List Zones', req('GET', 'shipping/zones', { query: [['search', '', true], ['isActive', '', true], ['dateRange', '', true]] })),
      item('Create Zone', req('POST', 'shipping/zones', { body: { name: 'Greater Cairo', is_active: '1', sort_order: '0', regions: [{ regionable_type: 'city', regionable_id: '1' }, { regionable_type: 'state', regionable_id: '3' }] } })),
      item('Show Zone', req('GET', 'shipping/zones/:zone', { v: { zone: '1' } })),
      item('Update Zone', req('PUT', 'shipping/zones/:zone', { v: { zone: '1' }, body: { name: 'Greater Cairo', is_active: '1', sort_order: '0', regions: [{ regionable_type: 'city', regionable_id: '1' }] } })),
      item('Delete Zone', req('DELETE', 'shipping/zones/:zone', { v: { zone: '1' } }))
    ], [
      'Geographic delivery zones for the tenant storefront (Modules/Shipping): a zone groups',
      'countries/states/cities and shipping methods hang off it.',
      'Guard: tenant-api. Permissions: shipping-zones.{show,create,update,destroy}.',
      'StoreShippingZoneRequest: name (required, max 255), is_active (bool), sort_order (int >= 0),',
      'regions[] optional polymorphic list {regionable_type in country|state|city, regionable_id} —',
      'each referenced Area entity must exist (422 invalid-regionable otherwise). Update makes name',
      'optional and only rewrites regions when the regions key is actually sent.',
      'Filters (ShippingZoneFilter): search (zone name OR owning tenant name/code), isActive,',
      'dateRange [from, to] on created_at. Paginated 15/page, hard-coded (no per_page input).',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipping / Methods', [
      item('List Methods', req('GET', 'shipping/methods', { query: [['search', '', true], ['type', '', true], ['shippingZoneId', '', true], ['isActive', '', true], ['dateRange', '', true]] })),
      item('Zone Methods', req('GET', 'shipping/zones/:zone/methods', { v: { zone: '1' } })),
      item('Attach Method to Zone', req('POST', 'shipping/zones/:zone/methods', { v: { zone: '1' }, body: { name: 'Standard Delivery', description: '3-5 business days', type: '1', is_active: '1', sort_order: '0', estimated_days: '4', carrier: 'Aramex' } })),
      item('Show Method', req('GET', 'shipping/methods/:method', { v: { method: '1' } })),
      item('Update Method', req('PUT', 'shipping/methods/:method', { v: { method: '1' }, body: { name: 'Standard Delivery', type: '1', is_active: '1', sort_order: '0', estimated_days: '4', carrier: 'Aramex' } })),
      item('Delete Method', req('DELETE', 'shipping/methods/:method', { v: { method: '1' } }))
    ], [
      'Delivery methods (flat rate, weight-based, free, pickup) attached to zones (Modules/Shipping).',
      'Guard: tenant-api. Permissions: shipping-methods.{show,create,update,destroy}.',
      'Create is nested under a zone (POST shipping/zones/{zone}/methods); the rest are flat by id.',
      'StoreShippingMethodRequest: name (required, max 255 — astrotomic translatable, scalar accepted),',
      'description, type in ShippingMethodType int (1=flat_rate, 2=weight_based, 3=free, 4=pickup),',
      'is_active, sort_order (int >= 0), estimated_days (nullable int >= 0), carrier (max 255).',
      'Update is all-sometimes.',
      'Filters (ShippingMethodFilter): search (method name), type, shippingZoneId, isActive, dateRange.',
      'Flat list paginates 15/page; the zone-nested list returns an unpaginated collection.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipping / Rates', [
      item('List Rates', req('GET', 'shipping/rates', { query: [['search', '', true], ['shippingMethodId', '', true], ['isFree', '', true], ['amountRange', '', true], ['dateRange', '', true]] })),
      item('Method Rates', req('GET', 'shipping/methods/:method/rates', { v: { method: '1' } })),
      item('Create Rate', req('POST', 'shipping/methods/:method/rates', { v: { method: '1' }, body: { min_order_amount: '0.00', max_order_amount: '1000.00', min_weight: '0', max_weight: '20', rate: '25.50', is_free: '0' } })),
      item('Show Rate', req('GET', 'shipping/rates/:rate', { v: { rate: '1' } })),
      item('Update Rate', req('PUT', 'shipping/rates/:rate', { v: { rate: '1' }, body: { min_order_amount: '0.00', max_order_amount: '1500.00', min_weight: '0', max_weight: '25', rate: '30.00', is_free: '0' } })),
      item('Delete Rate', req('DELETE', 'shipping/rates/:rate', { v: { rate: '1' } }))
    ], [
      'Price rules per shipping method (Modules/Shipping): a rate row holds an order-amount / weight',
      'window plus the charged amount. Guard: tenant-api. Permissions: shipping-rates.{show,create,update,destroy}.',
      'Create is nested under a method (POST shipping/methods/{method}/rates).',
      'StoreShippingRateRequest: rate (required, numeric >= 0), min_order_amount / max_order_amount /',
      'min_weight / max_weight (nullable numeric >= 0), is_free (bool). Update makes rate optional.',
      'Money is DECIMAL(10,2) — send strings, never floats.',
      'Filters (ShippingRateFilter): shippingMethodId, isFree, amountRange [min, max] on rate,',
      'dateRange — note there is NO text search on rates. Flat list paginates 15/page;',
      'the method-nested list returns an unpaginated collection.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    packing({ folder, item, req }, 'tenant'),
    folder('Shipments', [
      item('List Shipments', req('GET', 'shipments', { query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['dateRange', '', true]] })),
      item('Create Shipment', req('POST', 'shipments', { body: { order_id: '1', status: '1' }, description: 'Requires shipments.create. The server derives the seller from this store-owned order snapshot. Confirmed packing blocks additional parcels; reopen before handoff first.' })),
      item('Show Shipment', req('GET', 'shipments/:shipment', { v: { shipment: '1' } })),
      item('Update Shipment', req('PUT', 'shipments/:shipment', { v: { shipment: '1' }, body: { status: '5', carrier: 'DHL', tracking_number: 'DHL123456789', tracking_url: 'https://tracking.dhl.com/DHL123456789' } })),
      item('Add Tracking', req('POST', 'shipments/:shipment/tracking', { v: { shipment: '1' }, body: { carrier: 'DHL', tracking_number: 'DHL123456789', tracking_url: 'https://tracking.dhl.com/DHL123456789' } })),
      item('Add Event', req('POST', 'shipments/:shipment/events', { v: { shipment: '1' }, body: { status: '6', description: 'Delivered to recipient', location: 'Cairo, EG', occurred_at: '2026-08-14 10:30:00' } }))
    ], [
      'Fulfillment pipeline for tenant orders (Modules/Shipping): browse shipments, correct',
      'carrier/tracking data, append tracking or manual lifecycle events and create seller-consistent parcels.',
      'Creation derives seller ownership from the frozen order and refuses additions behind confirmed packing.',
      'Guard: tenant-api. Permissions: shipments.show (index/show), shipments.update,',
      'shipments.tracking (addTracking), shipments.events (addEvent), shipments.create (store).',
      'status in ShipmentStatus int: 1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit,',
      '6=delivered, 7=returned.',
      'UpdateShipmentRequest: status / carrier / tracking_number / tracking_url (all sometimes,',
      'strings max 255). AddTrackingRequest fills the same three fields and stamps dispatched.',
      'AddShipmentEventRequest: status (required, ShipmentStatus), description, location (max 255),',
      'occurred_at (date) — the event also syncs the shipment status and fires ShipmentStatusChanged.',
      'Filters (ShipmentFilter): search (carrier OR tracking_number LIKE), status, orderId, dateRange.',
      'Paginated 15/page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipment Labels', [
      item('List Labels', req('GET', 'shipments/:shipmentId/labels', { query: [['search', '', true]], v: { shipmentId: '1' } })),
      item('Create Label', req('POST', 'shipments/:shipmentId/labels', { v: { shipmentId: '1' }, formdata: [{ key: 'label', type: 'file', src: [] }, { key: 'provider_id', value: '1', type: 'text' }, { key: 'tracking_number', value: 'TRK123456789', type: 'text' }] })),
      item('Delete Label', req('DELETE', 'shipments/:shipmentId/labels/:id', { v: { shipmentId: '1', id: '1' } }))
    ], [
      'Shipping label records for a shipment (Modules/ShippingProvider). store first tries the',
      'tenant enabled carrier adapter, then falls back to the request-supplied manual upload',
      '(REQ-048-002) — with only ManualCarrier configured the manual path always runs.',
      'Guard: tenant-api. Permissions: shipping-labels.{show,create,destroy}.',
      'Nested under a tenant-owned shipment (shipmentId). Delete addresses the label id but',
      're-verifies tenant scope before removing.',
      'StoreShipmentLabelRequest is multipart: label file (required, pdf/zpl/png/jpg/jpeg, max 10MB),',
      'provider_id (required, exists in shipping_providers), tracking_number (optional, max 255).',
      'The list takes no filters — it returns every label of the shipment, unpaginated.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipping Providers', [
      item('List Providers', req('GET', 'shipping-providers', { query: [['search', '', true], ['isActive', '', true], ['dateRange', '', true]] })),
      item('Enable Provider', req('POST', 'shipping-providers/:providerId/enable', { v: { providerId: '1' } })),
      item('Activate Provider', req('POST', 'shipping-providers/:providerId/activate', { v: { providerId: '1' } })),
      item('Deactivate Provider', req('POST', 'shipping-providers/:providerId/deactivate', { v: { providerId: '1' } })),
      item('Update Provider Credentials', req('PUT', 'shipping-providers/:providerId/credentials', { v: { providerId: '1' }, body: { credentials: { api_key: 'pk_live_9f3c...', api_secret: 'sk_live_2b7a...', account_number: 'EG-100234' } } })),
      item('Detach Provider', req('DELETE', 'shipping-providers/:providerId', { v: { providerId: '1' } }))
    ], [
      'Per-tenant enablement of platform shipping carriers (Modules/ShippingProvider): enable a',
      'platform-registered provider for this tenant, store credentials, then activate/deactivate',
      'the binding. The list returns the tenant provider bindings with the provider relation.',
      'Guard: tenant-api. Permissions: shipping-providers.show (index), .enable (enable/activate/',
      'deactivate), .credentials, .destroy.',
      'enable always creates the binding ACTIVE — EnableShippingProviderRequest declares an optional',
      'is_active but the controller never reads it; enabling twice returns 422 (already-enabled),',
      'unknown provider id 404. activate/deactivate flip is_active; destroy detaches the provider.',
      'UpdateCredentialsRequest: credentials — a required map of non-empty strings (api_key,',
      'api_secret, account_number, ...). Stored encrypted (Crypt) and never surfaced in responses',
      '(only a has_credentials flag is returned).',
      'List filters: search (provider code/name + tenant name/code), isActive, dateRange.',
      'Paginated 15/page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Shipping Rate Quotes', [
      item('List Rate Quotes', req('GET', 'shipping-rate-quotes', { query: [['search', '', true], ['providerId', '', true], ['dateRange', '', true]] })),
      item('Create Rate Quote', req('POST', 'shipping-rate-quotes', { body: { provider_id: '1', currency_id: '1', shipment_id: '15', amount: '45.00', expires_at: '2026-08-21 12:00:00', metadata: { service: 'express', zone: 'CA' } } })),
      item('Show Rate Quote', req('GET', 'shipping-rate-quotes/:id', { v: { id: '1' } })),
      item('Delete Rate Quote', req('DELETE', 'shipping-rate-quotes/:id', { v: { id: '1' } }))
    ], [
      'Manual carrier rate quotes recorded for the tenant (Modules/ShippingProvider): a snapshot',
      'of an amount a provider quoted, optionally tied to a shipment. There is no update —',
      'delete and re-create instead.',
      'Guard: tenant-api. Permissions: shipping-rate-quotes.{show,create,destroy}.',
      'StoreProviderRateQuoteRequest: provider_id (required, exists in shipping_providers),',
      'currency_id (required, exists in currencies), amount (required, numeric >= 0),',
      'shipment_id (nullable int), expires_at (date after now), metadata (array).',
      'List filters: search (provider code/name + tenant name/code), providerId, dateRange.',
      'isActive is not a column on this table and is ignored if sent. Paginated 15/page.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Gift Cards', [
      item('List Gift Cards', req('GET', 'gift-cards', { query: [['search', '', true]] })),
      item('Issue Compensatory Card', req('POST', 'gift-cards', { body: { amount: '100.00', currency_id: 1, reason: 'Customer recovery', idempotency_key: 'gc-issue-001' } })),
      item('Gift Card Detail', req('GET', 'gift-cards/:publicId', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Suspend Gift Card', req('POST', 'gift-cards/:publicId/suspend', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Cancel Gift Card', req('POST', 'gift-cards/:publicId/cancel', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Adjust Gift Card', req('POST', 'gift-cards/:publicId/adjustments', { v: { publicId: '{{giftCardPublicId}}' }, body: { amount: '-5.00', reason: 'Correction', idempotency_key: 'gc-adjust-001' } })),
      item('Liability', req('GET', 'gift-card-liability')),
      item('Request Export', req('POST', 'gift-card-exports'))
    ], 'Tenant-scoped financial administration. Identifiers and exports remain masked. Policies are addressed by {type} ∈ purchased|compensatory (route whereIn constraint — anything else 404s).'),
    folder('SEO (tenant)', [
      item('List SEO Redirects', req('GET', 'seo/redirects', { query: [['search', '', true], ['type', '', true], ['isActive', '', true], ['dateRange', '', true], ['per_page', '15', true]] })),
      item('Create SEO Redirect', req('POST', 'seo/redirects', { body: { from_path: '/old-url', to_path: '/new-url', type: '301', is_active: true } })),
      item('Update SEO Redirect', req('PUT', 'seo/redirects/:redirect', { v: { redirect: '1' }, body: { from_path: '/old-url', to_path: '/new-url', type: '301', is_active: true } })),
      item('Delete SEO Redirect', req('DELETE', 'seo/redirects/:redirect', { v: { redirect: '1' } })),
      item('Get SEO Meta', req('GET', 'seo/meta/:entityType/:entityId', { v: { entityType: 'product', entityId: '1' } })),
      item('Upsert SEO Meta', req('PUT', 'seo/meta/:entityType/:entityId', { v: { entityType: 'product', entityId: '1' }, body: { title: 'Product page title', description: 'Meta description', keywords: 'keyword1, keyword2', og_image: '', canonical_url: '', noindex: false } })),
      item('Get SEO Settings', req('GET', 'seo/settings')),
      item('Update SEO Settings', req('PUT', 'seo/settings', { body: { seo_google_analytics_id: 'G-XXXXXXX', seo_google_tag_manager_id: 'GTM-XXXXXX', seo_facebook_pixel_id: '', seo_robots_custom: '', seo_noindex_out_of_stock: false, seo_sitemap_change_frequency: 'daily' } })),
      item('Regenerate Sitemap', req('POST', 'seo/sitemap/regenerate'))
    ], [
      'Full tenant SEO management surface (Modules/Seo). Guard tenant-api; permissions applied in',
      'the controller constructors: seo.redirects.manage, seo.meta.manage, seo.settings.manage,',
      'seo.sitemap.regenerate. tenant_id is always resolved from the auth claim, never the body.',
      '',
      'Redirects: type int carries real HTTP codes (recorded convention exception): 301 = Moved',
      'Permanently, 302 = Found. Store requires from_path + to_path (max 500 each) + type; update',
      'is all-sometimes. Filters: search (paths), type, isActive, dateRange, per_page (default 15).',
      '',
      'Meta: addressed by {entityType} ∈ product | category | page | brand (string keys, SeoEntityType',
      '1-4) + {entityId}. PUT upserts: title (max 200), description (max 5000), keywords (max 2000),',
      'og_image/canonical_url (max 500), noindex (boolean).',
      '',
      'Settings: analytics/tag-manager/pixel ids (max 50), seo_robots_custom (max 5000),',
      'seo_noindex_out_of_stock (boolean), seo_sitemap_change_frequency ∈ daily|weekly|monthly.',
      'Sitemap regenerate queues the sitemap rebuild job.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Recommendations (tenant curation)', [
      item('List Exclusions', req('GET', 'recommendations/exclusions', { query: [['search', '', true]] })),
      item('Add Exclusion', req('POST', 'recommendations/exclusions', { body: { product_id: '1', scope: '1' } })),
      item('Remove Exclusion', req('DELETE', 'recommendations/exclusions', { body: { product_id: '1', scope: '1' } })),
      item('Add Pin', req('POST', 'recommendations/pins', { body: { product_id: '1', related_product_id: '2', placement: '1', sort_order: '0' } })),
      item('Remove Pin', req('DELETE', 'recommendations/pins', { body: { product_id: '1', related_product_id: '2', placement: '1' } })),
      item('Recommendation Performance', req('GET', 'recommendations/performance'))
    ], [
      'Tenant curation of the storefront recommendation rails (Modules/RecommendationEngine):',
      'exclude products from rails, hand-pin products into related/frequently-bought rails, and',
      'read rail performance counters. Guard tenant-api; permissions recommendations.show',
      '(exclusions list + performance) and recommendations.manage (writes).',
      '',
      'StoreExclusionRequest: product_id (required, exists in products) + scope (required int:',
      'RecommendationExclusionScope 1=ALL rails, 2=similar, 3=fbt, 4=personalized, 5=trending).',
      'DELETE exclusions/pins are body-addressed (same keys, no {id} path param). StorePinRequest:',
      'product_id + related_product_id (both required, must differ) + optional placement',
      '(RecommendationPlacement 1=product_page, 2=cart_page, 3=homepage, 4=checkout_page) and',
      'sort_order (>= 0). tenant_id is stamped from the guard, never the body.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Storefront Settings (tenant)', [
      item('Get Storefront Settings', req('GET', 'storefront/settings')),
      item('Update Storefront Settings', req('PUT', 'storefront/settings', { body: { announcement_bar_enabled: true, announcement_bar_text: 'Summer sale is live!', announcement_bar_url: '/shop', announcement_bar_pages: ['home', 'shop'], announcement_bar_expires_at: null, maintenance_mode: false, maintenance_message: '', cookie_consent_enabled: true, footer_copyright_text: '© 2026 Acme Store', social_links: { facebook: 'https://facebook.com/acme', instagram: 'https://instagram.com/acme' }, favicon: null, logo: null } })),
      item('Get Storefront Design Workspace', req('GET', 'storefront/design')),
      item('Publish Design and Banner Drafts', req('POST', 'storefront/design/publish', { body: { revision: 0 }, description: 'Replace revision with the current workspace revision from Get Storefront Design Workspace.' })),
      item('Get Home Config', req('GET', 'storefront/home-config')),
      item('Update Home Config', req('PUT', 'storefront/home-config', { body: { home_config: { sections: [{ type: 'banner_placement', placement: 'homepage_hero', label: 'Hero', limit: '5' }, { type: 'featured_category', category_id: '1', label: 'Electronics', limit: '8' }, { type: 'featured_products', label: 'Best Sellers', limit: '12' }] } } }))
    ], [
      'The acting tenant\'s storefront presentation settings and home-page layout (Modules/Storefront,',
      'REQ-073). Guard tenant-api; permissions storefront.settings.manage (settings) and',
      'storefront.home.manage (home-config) — the tenant is the JWT one, no id segment.',
      '',
      'UpdateStorefrontSettingsRequest (all sometimes): announcement_bar_enabled/text/url,',
      'maintenance_mode + maintenance_message (max 1000 — flipping maintenance ON immediately 503s',
      'the public storefront group), cookie_consent_enabled, footer_copyright_text (max 255),',
      'social_links (map of platform names to HTTP or HTTPS URLs), favicon/logo (HTTPS URLs, max 255),',
      'and home_config (same shape as the dedicated endpoint). Announcement URLs accept storefront paths',
      'such as /shop and HTTP or HTTPS URLs. announcement_bar_pages is empty for all pages.',
      'announcement_bar_expires_at is an optional ISO 8601 instant.',
      '',
      'UpdateHomeConfigRequest: home_config.sections[] where type ∈ banner_placement |',
      'featured_category | featured_products, with placement (max 100) for banner_placement,',
      'category_id for featured_category, optional label (max 100) and limit (1..48) for all.',
      'Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.'
    ].join('\n')),
    folder('Settings (own tenant)', [
      item('Get My Settings', req('GET', 'settings')),
      item('Update My Settings', req('PUT', 'settings', { body: { currency_id: 1, shipping_origin_country_id: 65, shipping_origin_state_id: 3236, shipping_origin_city_id: 42085, return_window_days: 30, allow_guest_checkout: false, vendor_marketplace_enabled: true }, description: DESC_UPDATE_MY_SETTINGS })),
      item('Export My Settings', req('GET', 'settings/export'))
    ], [
      'The acting tenant\'s OWN settings (Modules/Settings, REQ-032-002). There is deliberately no',
      '{id} segment and no tenant_id body field: the tenant comes from the JWT every time, so',
      'cross-tenant access is not "rejected", it is unrepresentable. A tenant_id sent in the body is',
      'stripped, never honoured.',
      '',
      'WRITABLE here: currency_id, shipping_origin_country_id, shipping_origin_state_id,',
      'shipping_origin_city_id, allow_guest_checkout, vendor_marketplace_enabled, return_window_days.',
      'NOT writable here (platform-admin only, returns 422 — an explicit refusal, not a silent drop):',
      'vendor_product_auto_publish.',
      'NOT writable anywhere (derived, read-only): timezone, tax_rate.',
      'An unregistered key is also 422. Booleans accept true/false or 1/0.',
      'The shipping_origin_* trio is validated as a unit: send all three together (state must belong',
      'to the country, city to the state), or none. Send all three as null to clear the origin.',
      '',
      'GET responses carry a `writable` flag per field, so a UI can render admin-only terms read-only',
      'instead of offering an edit that will come back 422.',
      '',
      'EXPORT is offered; IMPORT is NOT (REQ-032-009). An import writes the two admin-only keys above,',
      'so exposing it here would be a way around the whitelist — POST /settings/import does not exist',
      'on this surface (404). Take a snapshot here, have a platform admin apply it via',
      'POST {{adminUrl}}/v1/settings/tenants/{id}/import.',
      '',
      'Changes take effect on the very next read — the cache entry is invalidated synchronously after',
      'the write commits, not left to TTL expiry.',
      '',
      'Permissions: settings.show / settings.manage / settings.export.'
    ].join('\n'))
  ]
};

fs.writeFileSync(path.join(__dirname, 'Tenant APIs.postman_collection.json'), JSON.stringify(collection, null, 2) + '\n');
console.log('Tenant collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
