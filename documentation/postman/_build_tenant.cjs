// Generates Tenant-APIs.postman_collection.json from actual routes (tenant-api guard)
// Run: node documentation/postman/_build_tenant.cjs
const fs = require('fs');
const path = require('path');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{tenantUrl}}/${segs.join('/')}`, host: ['{{tenantUrl}}'], path: segs };
  if (opts.query) out.query = opts.query.map(([k, v, d]) => ({ key: k, value: v, disabled: !!d }));
  if (opts.v) out.variable = Object.entries(opts.v).map(([k, val]) => ({ key: k, value: val }));
  return out;
}
function req(method, p, { body, query, v, formdata } = {}) {
  const header = [JSON_HDR];
  let bodyObj;
  if (formdata) bodyObj = { mode: 'formdata', formdata };
  else if (body !== undefined) {
    header.push(CT_HDR);
    bodyObj = { mode: 'raw', raw: typeof body === 'string' ? body : JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } };
  }
  return { method, header, ...(bodyObj ? { body: bodyObj } : {}), url: url(p, { query, v }) };
}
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
      'Modules/ContactMessage (tenant-scoped), Modules/SupportTicket (tenant-scoped),',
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
      'auto-merged from the authenticated tenant context (never sent by client). The remaining',
      'ecommerce CRUD modules expose NO tenant-api routes (their CRUD lives under',
      'user-api/vendor-api/admin-api). Pricing has NO tenant-api surface — vendors own prices.'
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
    folder('Dealer Platform (other tenants)', [
      item('List Other Tenants', req('GET', 'dealer-platform/tenants')),
      item('Get Other Tenant', req('GET', 'dealer-platform/tenants/:id', { v: { id: '1' } }))
    ]),
    folder('Tenant Branches', [
      item('List Tenant Branches', req('GET', 'tenant-branches')),
      item('Branches by Tenant', req('GET', 'tenant-branches/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Create Branch', req('POST', 'tenant-branches', { body: { 'en.name': '', tenant_id: '1', address: { address: '', latitude: 0, longitude: 0 }, phone: '', email: '' } })),
      item('Update Branch', req('PUT', 'tenant-branches/:id', { v: { id: '1' }, body: { 'en.name': '', tenant_id: '1', address: { address: '', latitude: 0, longitude: 0 } } })),
      item('Delete Branch', req('DELETE', 'tenant-branches/:id', { v: { id: '1' } }))
    ], 'StoreTenantBranchRequest: {locale}.name (unique per tenant), tenant_id, address{address,latitude,longitude}, phone, email.'),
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
      item('List Tenant Roles', req('GET', 'tenant-roles')),
      item('Tenant Roles Dropdown', req('GET', 'tenant-roles/list-dropdown')),
      item('All Tenant Roles (no pagination)', req('GET', 'tenant-roles/all')),
      item('Get Tenant Role', req('GET', 'tenant-roles/:id', { v: { id: '1' } }))
    ], 'Tenant surface is read-only for roles — create/update/delete live on the admin surface only.'),
    folder('Users (tenant-scoped)', [
      item('List Users', req('GET', 'users', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Users Dropdown', req('GET', 'users/list-dropdown')),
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
      item('Dashboard', req('GET', 'dashboard')),
      item('Get Configs', req('GET', 'configs')),
      item('Web Configs', req('GET', 'configs/web')),
      item('Mobile Configs', req('GET', 'configs/mobile')),
      item('Terms', req('GET', 'configs/terms')),
      item('Client Terms', req('GET', 'configs/client-terms')),
      item('List Colors', req('GET', 'colors')),
      item('List Tags', req('GET', 'tags')),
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
      item('List Countries', req('GET', 'area/countries', { query: [['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } }))
    ], 'Platform-wide geography reference data — global, NOT tenant-scoped, so the usual cross-tenant 404 rule does not apply. Read-only: the tenant surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record (enforced explicitly, because the tenant guard bypasses App\\Scopes\\ActiveScope). Optional filters: ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic. config/tenant_acl.php registers {countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:tenant-api is the only gate.'),
    folder('Currencies (read-only)', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true]] })),
      item('Currencies Dropdown', req('GET', 'currencies/list-dropdown')),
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
    folder('Contact Messages (tenant-scoped)', [
      item('List Contact Messages', req('GET', 'contact-messages', { query: [['search', '', true], ['status', '', true], ['userId', '', true]] })),
      item('Get Contact Message', req('GET', 'contact-messages/:id', { v: { id: '1' } })),
      item('Update Contact Status', req('PATCH', 'contact-messages/:id/update-status', { v: { id: '1' }, body: { status: 2, feedback: '' } })),
      item('Delete Contact Message', req('DELETE', 'contact-messages/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). status int enum (ContactMessageStatus): 1=new, 2=in_review, 3=replied, 4=closed. updated_by stamped from auth.'),
    folder('Support Tickets (tenant-scoped)', [
      item('List Support Tickets', req('GET', 'support-tickets', { query: [['search', '', true], ['status', '', true], ['priority', '', true], ['creatorType', '', true], ['creatorId', '', true]] })),
      item('Get Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Update Support Ticket', req('PUT', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3 } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). status int enum: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. priority int enum: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response/status supplied.'),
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
      item('Taxes Dropdown', req('GET', 'taxes/list-dropdown')),
      item('Get Tax', req('GET', 'taxes/:tax', { v: { tax: '1' } })),
      item('Create Tax', req('POST', 'taxes', { body: { 'en.name': '', 'ar.name': '', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Update Tax', req('PUT', 'taxes/:tax', { v: { tax: '1' }, body: { 'en.name': '', 'ar.name': '', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Toggle Tax Active', req('PATCH', 'taxes/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Tax', req('DELETE', 'taxes/:tax', { v: { tax: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. No export endpoint on the tenant surface.'),
    folder('Products (tenant catalog)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['vendorId', '', true], ['brandId', '', true], ['categoryId', '', true], ['isFeatured', '', true], ['dateRange', '', true]] })),
      item('Products Dropdown', req('GET', 'product/products/list-dropdown')),
      item('Export Products', req('POST', 'product/products/export')),
      item('Import Products', req('POST', 'product/products/import', { formdata: importFile })),
      item('Get Product', req('GET', 'product/products/:id', { v: { id: '1' } })),
      item('Create Product', req('POST', 'product/products', { body: { 'en.name': '', 'ar.name': '', type: '1', status: '1', sku: '', slug: '', brand_id: '', categories: [], weight: '', weight_unit: '1', sort_order: '0', is_featured: '0', published_at: '' } })),
      item('Update Product', req('PUT', 'product/products/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', status: '1', sku: '', slug: '', brand_id: '', categories: [], sort_order: '0', is_featured: '0', published_at: '' } })),
      item('Publish Product', req('POST', 'product/products/:id/publish', { v: { id: '1' } })),
      item('Unpublish Product', req('POST', 'product/products/:id/unpublish', { v: { id: '1' } })),
      item('Delete Product', req('DELETE', 'product/products/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status ∈ ProductStatus (1=draft, 2=active, 3=inactive, 4=archived, 5=under_review). brand_id/categories must belong to the same tenant. weight_unit ∈ WeightUnit (1=g, 2=kg, 3=lb). image is multipart (nullable). publish/unpublish flip published_at. Permissions: catalog.products.{show,create,update,destroy,export,import}.'),
    folder('Product Variants', [
      item('List Variants', req('GET', 'product/products/:productId/variants', { v: { productId: '1' } })),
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
      item('List Attributes', req('GET', 'product/attributes')),
      item('Get Attribute', req('GET', 'product/attributes/:id', { v: { id: '1' } })),
      item('Create Attribute', req('POST', 'product/attributes', { body: { 'en.name': '', 'ar.name': '', type: '1', attribute_group_id: '', is_filterable: '0', is_required: '0', sort_order: '0', values: [{ 'en.label': '', 'en.value': '', color_hex: '', sort_order: '0' }] } })),
      item('Update Attribute', req('PUT', 'product/attributes/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', attribute_group_id: '', is_filterable: '0', is_required: '0', sort_order: '0' } })),
      item('Delete Attribute', req('DELETE', 'product/attributes/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). type ∈ AttributeType (1=select, 2=text, 3=color, 4=boolean). attribute_group_id nullable FK to attribute_groups in the same tenant. values[] optional inline creation (translatable label/value per locale, color_hex for color type).'),
    folder('Attribute Groups', [
      item('List Attribute Groups', req('GET', 'product/attribute-groups')),
      item('Get Attribute Group', req('GET', 'product/attribute-groups/:id', { v: { id: '1' } })),
      item('Create Attribute Group', req('POST', 'product/attribute-groups', { body: { 'en.name': '', 'ar.name': '', sort_order: '0' } })),
      item('Update Attribute Group', req('PUT', 'product/attribute-groups/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', sort_order: '0' } })),
      item('Delete Attribute Group', req('DELETE', 'product/attribute-groups/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). sort_order nullable integer.'),
    folder('Attribute Values', [
      item('List Attribute Values', req('GET', 'product/attribute-values')),
      item('Get Attribute Value', req('GET', 'product/attribute-values/:id', { v: { id: '1' } })),
      item('Create Attribute Value', req('POST', 'product/attribute-values', { body: { attribute_id: '1', 'en.label': '', 'en.value': '', 'ar.label': '', 'ar.value': '', color_hex: '', sort_order: '0' } })),
      item('Update Attribute Value', req('PUT', 'product/attribute-values/:id', { v: { id: '1' }, body: { attribute_id: '1', 'en.label': '', 'en.value': '', color_hex: '', sort_order: '0' } })),
      item('Delete Attribute Value', req('DELETE', 'product/attribute-values/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant. attribute_id must exist in the current tenant. {locale}.label + {locale}.value required per supported locale (en, ar). color_hex nullable (max 7, for color-type attributes). sort_order nullable integer.'),
    folder('Flash Sales (tenant)', [
      item('List Flash Sales', req('GET', 'flash-sales', { query: [['search', '', true], ['status', '', true], ['dateRange', '', true]] })),
      item('Get Flash Sale', req('GET', 'flash-sales/:id', { v: { id: '1' } })),
      item('Create Flash Sale', req('POST', 'flash-sales', { body: { name: { en: '', ar: '' }, description: { en: '' }, slug: { en: '' }, starts_at: '', ends_at: '' } })),
      item('Update Flash Sale', req('PUT', 'flash-sales/:id', { v: { id: '1' }, body: { name: { en: '' }, starts_at: '', ends_at: '' } })),
      item('Activate Flash Sale', req('POST', 'flash-sales/:id/activate', { v: { id: '1' } })),
      item('End Flash Sale', req('POST', 'flash-sales/:id/end', { v: { id: '1' } })),
      item('Cancel Flash Sale', req('POST', 'flash-sales/:id/cancel', { v: { id: '1' } })),
      item('Delete Flash Sale', req('DELETE', 'flash-sales/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). StoreFlashSaleRequest: name (translatable array, required per locale), description/slug translatable arrays (optional), starts_at/ends_at nullable dates (ends > starts), image multipart (jpeg/png/webp, max 5MB). Status transitions via activate/end/cancel are state-machine-guarded (422 on invalid transition). Permissions: flash-sales.{show,create,update,destroy,activate,end,cancel}.'),
    folder('Flash Sale Products', [
      item('List Flash Sale Products', req('GET', 'flash-sales/:flashSaleId/products', { v: { flashSaleId: '1' } })),
      item('Add Product to Flash Sale', req('POST', 'flash-sales/:flashSaleId/products', { v: { flashSaleId: '1' }, body: { variant_id: '1', sale_price: '0.00', stock_limit: '', is_active: '1' } })),
      item('Remove Product from Flash Sale', req('DELETE', 'flash-sales/:flashSaleId/products/:variantId', { v: { flashSaleId: '1', variantId: '1' } }))
    ], 'Nested under a tenant-owned flash sale (flashSaleId). StoreFlashSaleProductRequest: variant_id (exists in product_variants), sale_price numeric >= 0, stock_limit nullable integer >= 1, is_active ∈ 0|1. Wrong-tenant flash sale → 404.'),
    folder('Banners (tenant)', [
      item('List Banners', req('GET', 'banners', { query: [['search', '', true], ['isActive', '', true], ['placement', '', true], ['dateRange', '', true]] })),
      item('Get Banner', req('GET', 'banners/:id', { v: { id: '1' } })),
      item('Create Banner', req('POST', 'banners', { formdata: [{ key: 'en.title', value: '', type: 'text' }, { key: 'ar.title', value: '', type: 'text' }, { key: 'en.subtitle', value: '', type: 'text' }, { key: 'ar.subtitle', value: '', type: 'text' }, { key: 'en.description', value: '', type: 'text' }, { key: 'ar.description', value: '', type: 'text' }, { key: 'link_url', value: '', type: 'text' }, { key: 'link_target', value: '_self', type: 'text' }, { key: 'placement', value: '1', type: 'text' }, { key: 'sort_order', value: '0', type: 'text' }, { key: 'is_active', value: '1', type: 'text' }, { key: 'starts_at', value: '', type: 'text' }, { key: 'ends_at', value: '', type: 'text' }, { key: 'image', type: 'file', src: [] }, { key: 'mobile_image', type: 'file', src: [] }] })),
      item('Update Banner', req('PUT', 'banners/:id', { v: { id: '1' }, formdata: [{ key: 'en.title', value: '', type: 'text' }, { key: 'ar.title', value: '', type: 'text' }, { key: 'en.subtitle', value: '', type: 'text' }, { key: 'ar.subtitle', value: '', type: 'text' }, { key: 'en.description', value: '', type: 'text' }, { key: 'ar.description', value: '', type: 'text' }, { key: 'link_url', value: '', type: 'text' }, { key: 'link_target', value: '_self', type: 'text' }, { key: 'placement', value: '1', type: 'text' }, { key: 'sort_order', value: '0', type: 'text' }, { key: 'is_active', value: '1', type: 'text' }, { key: 'starts_at', value: '', type: 'text' }, { key: 'ends_at', value: '', type: 'text' }, { key: 'image', type: 'file', src: [] }, { key: 'mobile_image', type: 'file', src: [] }] })),
      item('Toggle Banner Active', req('PATCH', 'banners/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Banner', req('DELETE', 'banners/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id auto-merged from auth — do NOT send it. Multipart: {locale}.title required per supported locale (en, ar); {locale}.subtitle/description optional. image + mobile_image are multipart files. link_url nullable URL; link_target ∈ _self|_blank|_parent|_top. placement ∈ BannerPlacement (1=homepage_hero, 2=homepage_promo, 3=category_top, 4=product_page_side, 5=popup, 6=sidebar_sticky). is_active tinyInteger (0/1). starts_at/ends_at nullable dates. Permissions: banners.{show,create,update,destroy}.'),
    folder('Inventory Locations (tenant)', [
      item('List Locations', req('GET', 'inventory/locations', { query: [['search', '', true], ['type', '', true], ['isActive', '', true]] })),
      item('Get Location', req('GET', 'inventory/locations/:id', { v: { id: '1' } })),
      item('Create Location', req('POST', 'inventory/locations', { body: { code: '', name: { en: '', ar: '' }, type: '1', tenant_branch_id: '', is_active: '1' } })),
      item('Update Location', req('PUT', 'inventory/locations/:id', { v: { id: '1' }, body: { code: '', name: { en: '' }, type: '1', tenant_branch_id: '', is_active: '1' } })),
      item('Delete Location', req('DELETE', 'inventory/locations/:id', { v: { id: '1' } }))
    ], 'Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id auto-merged from auth. StoreInventoryLocationRequest: code (required, max 50, unique per tenant), name (translatable array; name.en required, name.ar nullable), type ∈ InventoryLocationType (1=warehouse, 2=store, 3=virtual), tenant_branch_id nullable FK, is_active nullable boolean. Permissions: inventory.locations.{show,create,update,destroy}.'),
    folder('Inventory Balances (tenant)', [
      item('List Balances', req('GET', 'inventory/balances', { query: [['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] })),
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
    folder('Gift Cards', [
      item('List Gift Cards', req('GET', 'gift-cards')),
      item('Issue Compensatory Card', req('POST', 'gift-cards', { body: { amount: '100.00', currency_id: 1, reason: 'Customer recovery', idempotency_key: 'gc-issue-001' } })),
      item('Gift Card Detail', req('GET', 'gift-cards/:publicId', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Suspend Gift Card', req('POST', 'gift-cards/:publicId/suspend', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Cancel Gift Card', req('POST', 'gift-cards/:publicId/cancel', { v: { publicId: '{{giftCardPublicId}}' } })),
      item('Adjust Gift Card', req('POST', 'gift-cards/:publicId/adjustments', { v: { publicId: '{{giftCardPublicId}}' }, body: { amount: '-5.00', reason: 'Correction', idempotency_key: 'gc-adjust-001' } })),
      item('Get Policy', req('GET', 'gift-card-policies/compensatory')),
      item('Update Policy', req('PUT', 'gift-card-policies/compensatory', { body: { maximum_amount: '10000.00', reservation_ttl_minutes: 30 } })),
      item('Liability', req('GET', 'gift-card-liability')),
      item('Request Export', req('POST', 'gift-card-exports'))
    ], 'Tenant-scoped financial administration. Identifiers and exports remain masked.'),
    folder('Settings (own tenant)', [
      item('Get My Settings', req('GET', 'settings')),
      item('Update My Settings', req('PUT', 'settings', { body: { timezone: 'Africa/Cairo', tax_mode: 'inclusive', tax_percentage: '14.00', return_window_days: 30, allow_guest_checkout: false, marketplace_mode: 'multi_vendor', vendor_marketplace_enabled: true, low_stock_threshold: 5 } })),
      item('Export My Settings', req('GET', 'settings/export'))
    ], [
      'The acting tenant\'s OWN settings (Modules/Settings, REQ-032-002). There is deliberately no',
      '{id} segment and no tenant_id body field: the tenant comes from the JWT every time, so',
      'cross-tenant access is not "rejected", it is unrepresentable. A tenant_id sent in the body is',
      'stripped, never honoured.',
      '',
      'WRITABLE here: currency_id, timezone, tax_mode, tax_percentage, shipping_origin_country_id,',
      'shipping_origin_city_id, allow_guest_checkout, marketplace_mode, vendor_marketplace_enabled,',
      'low_stock_threshold, return_window_days.',
      'NOT writable here (platform-admin only, returns 422 — an explicit refusal, not a silent drop):',
      'payment_gateway, vendor_product_auto_publish.',
      'An unregistered key is also 422. Booleans accept true/false or 1/0.',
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
