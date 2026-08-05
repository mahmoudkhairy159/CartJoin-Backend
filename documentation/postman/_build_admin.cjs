// Generates Admin-APIs.postman_collection.json from actual routes (Modules admin-api guard)
// Run: node documentation/postman/_build_admin.cjs
const fs = require('fs');
const path = require('path');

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
function req(method, p, { body, query, v, formdata } = {}) {
  const header = [JSON_HDR];
  let bodyObj;
  if (formdata) {
    bodyObj = { mode: 'formdata', formdata };
  } else if (body !== undefined) {
    header.push(CT_HDR);
    bodyObj = { mode: 'raw', raw: typeof body === 'string' ? body : JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } };
  }
  return { method, header, ...(bodyObj ? { body: bodyObj } : {}), url: url(p, { query, v }) };
}
const item = (name, r) => ({ name, request: r });
const folder = (name, items, description) => ({ name, item: items, ...(description ? { description } : {}) });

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
      'Modules/Currency (global ISO 4217 currency catalog), Modules/ContactMessage,',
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
      '(en, ar). Import endpoints accept a multipart `file`. Most other ecommerce CRUD modules',
      '(Order, Cart, ...) expose NO admin-api routes — their CRUD lives under',
      'tenant-api / vendor-api / user-api. Product DOES expose cross-tenant',
      'moderation routes here.'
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
      item('Roles Dropdown', req('GET', 'roles/list-dropdown')),
      item('All Roles (no pagination)', req('GET', 'roles/list')),
      item('Get Role', req('GET', 'roles/:id', { v: { id: '1' } })),
      item('Create Role', req('POST', 'roles', { body: { 'en.name': '', 'en.description': '', permission_type: 'custom', permissions: [] } })),
      item('Update Role', req('PUT', 'roles/:id', { v: { id: '1' }, body: { 'en.name': '', permission_type: 'all', permissions: [] } })),
      item('Delete Role', req('DELETE', 'roles/:id', { v: { id: '1' } }))
    ]),
    folder('Admins', [
      item('List Admins', req('GET', 'admins', { query: [['search', '', true], ['isActive', '', true], ['roleId', '', true], ['blocked', '', true]] })),
      item('Admins Dropdown', req('GET', 'admins/list-dropdown')),
      item('Get Admin', req('GET', 'admins/:id', { v: { id: '1' } })),
      item('Create Admin', req('POST', 'admins', { body: { name: '', username: '', email: '', phone: '+1234567890', birth_date: '', is_active: '1', blocked: '0', role_id: '1', password: '', password_confirmation: '' } })),
      item('Update Admin', req('PUT', 'admins/:id', { v: { id: '1' }, body: { name: '', email: '', phone: '', is_active: '1', blocked: '0', role_id: '1' } })),
      item('Delete Admin', req('DELETE', 'admins/:id', { v: { id: '1' } })),
      item('Deactivate Admin', req('POST', 'admins/:id/deactivate', { v: { id: '1' } })),
      item('Export Admins', req('POST', 'admins/export')),
      item('Import Admins', req('POST', 'admins/import', { formdata: importFile })),
      item('Validate Import Admins', req('POST', 'admins/import/validate', { formdata: importFile }))
    ], 'StoreAdminRequest: name, username, email, phone (+), birth_date, is_active, blocked, role_id, password, password_confirmation, image (multipart). Update is multipart when uploading image.'),
    folder('Users', [
      item('List Users', req('GET', 'users', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Users Dropdown', req('GET', 'users/list-dropdown')),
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
      item('Tenants Dropdown', req('GET', 'tenants/list-dropdown')),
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
      item('Tenant Admins Dropdown', req('GET', 'tenant-admins/list-dropdown')),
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
      item('List Tenant Roles', req('GET', 'tenant-roles')),
      item('All Tenant Roles (no pagination)', req('GET', 'tenant-roles/all')),
      item('Get Tenant Role', req('GET', 'tenant-roles/:id', { v: { id: '1' } })),
      item('Create Tenant Role', req('POST', 'tenant-roles', { body: { 'en.name': '', 'en.description': '', permission_type: 'custom', permissions: [] } })),
      item('Update Tenant Role', req('PUT', 'tenant-roles/:id', { v: { id: '1' }, body: { 'en.name': '', permission_type: 'all', permissions: [] } })),
      item('Delete Tenant Role', req('DELETE', 'tenant-roles/:id', { v: { id: '1' } }))
    ]),
    folder('Tenant Branches', [
      item('List Tenant Branches', req('GET', 'tenant-branches')),
      item('Tenant Branches Dropdown', req('GET', 'tenant-branches/list-dropdown')),
      item('Branches by Tenant', req('GET', 'tenant-branches/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Create Branch', req('POST', 'tenant-branches', { body: { 'en.name': '', tenant_id: '1', address: { address: '', latitude: 0, longitude: 0 }, phone: '', email: '' } })),
      item('Update Branch', req('PUT', 'tenant-branches/:id', { v: { id: '1' }, body: { 'en.name': '', tenant_id: '1', address: { address: '', latitude: 0, longitude: 0 } } })),
      item('Delete Branch', req('DELETE', 'tenant-branches/:id', { v: { id: '1' } })),
      item('Export Tenant Branches', req('POST', 'tenant-branches/export')),
      item('Import Tenant Branches', req('POST', 'tenant-branches/import', { formdata: importFile })),
      item('Validate Import Branches', req('POST', 'tenant-branches/import/validate', { formdata: importFile }))
    ]),
    folder('Currencies', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true], ['isActive', '', true], ['createdBy', '', true], ['updatedBy', '', true]] })),
      item('Currencies Dropdown', req('GET', 'currencies/list-dropdown')),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } })),
      item('Create Currency', req('POST', 'currencies', { body: { 'en.name': '', 'ar.name': '', code: 'USD', symbol: '$', exchange_rate: '1.000000', is_active: '1' } })),
      item('Update Currency', req('PUT', 'currencies/:id', { v: { id: '1' }, body: { 'en.name': '', 'ar.name': '', code: 'USD', symbol: '$', exchange_rate: '1.000000', is_active: '1' } })),
      item('Delete Currency', req('DELETE', 'currencies/:id', { v: { id: '1' } })),
      item('Activate Currency', req('POST', 'currencies/:id/activate', { v: { id: '1' } })),
      item('Deactivate Currency', req('POST', 'currencies/:id/deactivate', { v: { id: '1' } }))
    ], 'Platform-level ISO 4217 reference data (not tenant-scoped). StoreCurrencyRequest: {locale}.name (required per supported locale), code (regex /^[A-Z]{3}$/, unique), symbol?, exchange_rate? (decimal:0,6, relative to USD), is_active?. created_by/updated_by stamped from auth (never sent). Currency is never hard-deleted in practice — deactivate via is_active=0; DELETE permitted for cleanup of an unreferenced row.'),
    folder('Geo / Areas', [
      item('List Countries', req('GET', 'area/countries', { query: [['search', '', true], ['isActive', '', true], ['code', '', true], ['per_page', '15', true]] })),
      item('Countries Dropdown', req('GET', 'area/countries/list-dropdown', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Get Country', req('GET', 'area/countries/:country', { v: { country: '1' } })),
      item('Create Country', req('POST', 'area/countries', { body: { en: { name: '' }, ar: { name: '' }, code: '', phone_code: '', longitude: '', latitude: '', is_active: '1' } })),
      item('Update Country', req('PUT', 'area/countries/:country', { v: { country: '1' }, body: { en: { name: '' }, ar: { name: '' }, code: '', phone_code: '', longitude: '', latitude: '', is_active: '1' } })),
      item('Toggle Country Active', req('PATCH', 'area/countries/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Countries', req('GET', 'area/countries/export', { query: [['search', '', true], ['isActive', '', true], ['code', '', true]] })),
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
      'country_id/state_id must exist. Update requests carry the same rule set as store.',
      '',
      'Admin reads bypass App\\Scopes\\ActiveScope, so inactive rows ARE visible here (unlike the',
      'tenant/vendor/user surfaces). List filters map to the EloquentFilter methods: search (translated',
      'name LIKE), isActive, code, countryId, stateId. Export streams an xlsx via BaseExportFile and',
      'accepts the same filters; it returns a 400 JSON envelope when the filtered set is empty.'
    ].join('\n')),
    folder('Core (Dashboard, Config, Tags, Colors)', [
      item('Dashboard', req('GET', 'dashboard')),
      item('Get Configs', req('GET', 'configs')),
      item('Update Configs', req('PUT', 'configs', { body: {} })),
      item('Tenant Terms', req('GET', 'configs/tenant-terms')),
      item('Client Terms', req('GET', 'configs/client-terms')),
      item('List Tags', req('GET', 'tags')),
      item('Tags Dropdown', req('GET', 'tags/list-dropdown')),
      item('Get Tag', req('GET', 'tags/:id', { v: { id: '1' } })),
      item('Create Tag', req('POST', 'tags', { body: { name: '', is_active: '1' } })),
      item('Update Tag', req('PUT', 'tags/:id', { v: { id: '1' }, body: { name: '', is_active: '1' } })),
      item('Delete Tag', req('DELETE', 'tags/:id', { v: { id: '1' } })),
      item('List Colors', req('GET', 'colors')),
      item('Colors Dropdown', req('GET', 'colors/list-dropdown')),
      item('Get Color', req('GET', 'colors/:id', { v: { id: '1' } })),
      item('Create Color', req('POST', 'colors', { body: { code: '#000000', 'en.title': '', 'ar.title': '' } })),
      item('Update Color', req('PUT', 'colors/:id', { v: { id: '1' }, body: { code: '#000000', 'en.title': '', 'ar.title': '' } })),
      item('Delete Color', req('DELETE', 'colors/:id', { v: { id: '1' } }))
    ], [
      'Core is platform-wide reference data — Colors, Tags and CoreConfig are NOT tenant-scoped.',
      '',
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
    folder('Contact Messages', [
      item('List Contact Messages', req('GET', 'contact-messages', { query: [['search', '', true], ['status', '', true], ['userId', '', true], ['tenantId', '', true], ['assignedToId', '', true]] })),
      item('Get Contact Message', req('GET', 'contact-messages/:id', { v: { id: '1' } })),
      item('Update Contact Status', req('PATCH', 'contact-messages/:id/update-status', { v: { id: '1' }, body: { status: 2, feedback: '', assigned_to_id: null } })),
      item('Delete Contact Message', req('DELETE', 'contact-messages/:id', { v: { id: '1' } })),
      item('Contact Messages Report', req('GET', 'reports/contact-messages')),
      item('Export Contact Messages Report', req('GET', 'reports/contact-messages/export'))
    ], 'status is an int-backed tinyInteger enum (ContactMessageStatus): 1=new, 2=in_review, 3=replied, 4=closed. updated_by stamped from auth on update-status.'),
    folder('Support Tickets', [
      item('List Support Tickets', req('GET', 'support-tickets', { query: [['search', '', true], ['status', '', true], ['priority', '', true], ['tenantId', '', true], ['creatorType', '', true], ['creatorId', '', true], ['assignedType', '', true], ['assignedId', '', true], ['reviewedBy', '', true]] })),
      item('Export Support Tickets', req('GET', 'support-tickets/export')),
      item('Get Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Update Support Ticket', req('PUT', 'support-tickets/:id', { v: { id: '1' }, body: { response: '', status: 3, priority: 3, assigned_id: null, assigned_type: null } }))
    ], 'status/priority are int-backed tinyInteger enums. SupportTicketStatus: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. SupportTicketPriority: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response or status is supplied.'),
    folder('FAQs', [
      item('List FAQs', req('GET', 'faqs', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['faqCategoryId', '', true]] })),
      item('FAQ Categories Dropdown', req('GET', 'faq-categories/list-dropdown')),
      item('Reorder FAQs', req('PUT', 'faqs/reorder', { body: { ids: [1, 2, 3] } })),
      item('Export FAQs', req('GET', 'faqs/export')),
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
      item('Export FAQ Categories', req('GET', 'faq-categories/export')),
      item('Delete FAQ Category', req('DELETE', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'FAQs are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreFaqRequest/StoreFaqCategoryRequest). {locale}.question + {locale}.answer required per supported locale (en, ar). is_active is tinyInteger (0/1). reorder accepts an ordered ids array and rewrites sort_order. toggleIsActive flips is_active. faq_category_id is nullable.'),
    folder('Brands', [
      item('List Brands', req('GET', 'brands', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['websiteUrl', '', true]] })),
      item('Brands Dropdown', req('GET', 'brands/list-dropdown', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true]] })),
      item('Export Brands', req('GET', 'brands/export')),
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
      item('Export Categories', req('GET', 'category/categories/export')),
      item('Get Category', req('GET', 'category/categories/:id', { v: { id: '1' } })),
      item('Create Category', req('POST', 'category/categories', { formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'tenant_id', value: '1' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile, { key: 'icon', type: 'file', src: [] }] })),
      item('Update Category', req('PUT', 'category/categories/:id', { v: { id: '1' }, formdata: [{ key: 'en.name', value: '' }, { key: 'ar.name', value: '' }, { key: 'en.slug', value: '' }, { key: 'ar.slug', value: '' }, { key: 'en.meta_title', value: '' }, { key: 'ar.meta_title', value: '' }, { key: 'en.meta_description', value: '' }, { key: 'ar.meta_description', value: '' }, { key: 'en.description', value: '' }, { key: 'ar.description', value: '' }, { key: 'parent_id', value: '' }, { key: 'sort_order', value: '0' }, { key: 'is_active', value: '1' }, ...imgFile, { key: 'icon', type: 'file', src: [] }] })),
      item('Toggle Category Active', req('PATCH', 'category/categories/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Category', req('DELETE', 'category/categories/:id', { v: { id: '1' } }))
    ], 'Categories are tenant-scoped and self-referencing (parent_id, adjacency list). Admin is global — tenant_id must be supplied on create (StoreCategoryRequest). {locale}.name + {locale}.slug required per supported locale (en, ar), unique per (tenant, locale, slug); {locale}.meta_title/meta_description/description optional. parent_id nullable, must reference an existing category (and not itself on update). image/icon are multipart file uploads. is_active is tinyInteger (0/1). toggleIsActive flips is_active. tree returns the nested subtree (any depth) for ?tenant_id=...'),
    folder('Taxes', [
      item('List Taxes', req('GET', 'taxes', { query: [['search', '', true], ['isActive', '', true], ['tenantId', '', true], ['countryId', '', true]] })),
      item('Taxes Dropdown', req('GET', 'taxes/list-dropdown')),
      item('Export Taxes', req('GET', 'taxes/export')),
      item('Get Tax', req('GET', 'taxes/:tax', { v: { tax: '1' } })),
      item('Create Tax', req('POST', 'taxes', { body: { 'en.name': '', 'ar.name': '', tenant_id: '1', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Update Tax', req('PUT', 'taxes/:tax', { v: { tax: '1' }, body: { 'en.name': '', 'ar.name': '', tenant_id: '1', code: 'VAT', rate: '15.0000', country_id: null, is_active: '1' } })),
      item('Toggle Tax Active', req('PATCH', 'taxes/:id/toggle-is-active', { v: { id: '1' } })),
      item('Delete Tax', req('DELETE', 'taxes/:tax', { v: { tax: '1' } }))
    ], 'Taxes are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreTaxRequest). {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. Export streams an xlsx via the TaxesExport (BaseExportFile).'),
    folder('Products (cross-tenant moderation)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['tenantId', '', true], ['vendorId', '', true], ['brandId', '', true], ['categoryId', '', true], ['isFeatured', '', true], ['dateRange', '', true]] })),
      item('Get Product', req('GET', 'product/products/:id', { v: { id: '1' } })),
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
    folder('Inventory Balances (cross-tenant)', [
      item('List Inventory Balances', req('GET', 'inventory/balances', { query: [['tenantId', '', true], ['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] }))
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
      item('Vendors Dropdown', req('GET', 'vendors/list-dropdown')),
      item('Get Vendor', req('GET', 'vendors/:id', { v: { id: '1' } })),
      item('Create Vendor', req('POST', 'vendors', { body: { 'en.name': '', 'en.description': '', slug: '', email: '', phone: '+1234567890', website: '', is_active: '1' } })),
      item('Update Vendor', req('PUT', 'vendors/:id', { v: { id: '1' }, body: { 'en.name': '', email: '', phone: '', website: '', is_active: '1' } })),
      item('Delete Vendor', req('DELETE', 'vendors/:id', { v: { id: '1' } })),
      item('Toggle Vendor Active', req('PUT', 'vendors/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Vendors', req('POST', 'vendors/export')),
      item('Import Vendors', req('POST', 'vendors/import', { formdata: importFile })),
      item('Validate Import Vendors', req('POST', 'vendors/import/validate', { formdata: importFile }))
    ], 'StoreVendorRequest: {locale}.name (required), slug/email unique, phone (+), logo (multipart). Slug auto-generated from name when omitted.'),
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
      item('List Platform Settings', req('GET', 'settings/platform')),
      item('Update Platform Settings', req('PUT', 'settings/platform', { body: { default_timezone: 'UTC', default_tax_mode: 'none', default_return_window_days: 14, default_allow_guest_checkout: true } }))
    ], [
      'Typed platform-wide registry (Modules/Settings, REQ-032-001). The set of valid keys lives in',
      'Modules/Settings/config/settings_registry.php — an UNREGISTERED key is rejected 422, not',
      'silently dropped (which is how Core\'s /configs endpoint used to behave).',
      '',
      'Keys: default_currency_id, default_timezone, default_tax_mode, default_tax_percentage,',
      'default_allow_guest_checkout, default_marketplace_mode, default_vendor_marketplace_enabled,',
      'default_low_stock_threshold, default_return_window_days, default_vendor_product_auto_publish,',
      'payment_providers_enabled, payment_provider_shared_secret, max_vendors_per_tenant,',
      'max_products_per_vendor.',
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
      item('Update Tenant Settings', req('PUT', 'settings/tenants/:id', { v: { id: '1' }, body: { timezone: 'Africa/Cairo', tax_mode: 'inclusive', tax_percentage: '14.00', return_window_days: 30, allow_guest_checkout: false, marketplace_mode: 'multi_vendor', vendor_marketplace_enabled: true, payment_gateway: 'stripe', vendor_product_auto_publish: false } })),
      item('Export Tenant Settings', req('GET', 'settings/tenants/:id/export', { v: { id: '1' } })),
      item('Import Tenant Settings (inline payload)', req('POST', 'settings/tenants/:id/import', { v: { id: '2' }, body: { version: 1, settings: { timezone: 'Africa/Cairo', tax_mode: 'inclusive', return_window_days: 30, allow_guest_checkout: false } } })),
      item('Import Tenant Settings (clone another tenant)', req('POST', 'settings/tenants/:id/import', { v: { id: '2' }, body: { source_tenant_id: 1 } }))
    ], [
      'Any tenant\'s settings, addressed by the route {id} (REQ-032-002). This is the ONE surface',
      'where a tenant id is not resolved from the acting principal — a platform admin is cross-tenant',
      'by design and has no tenant of their own. A tenant with no settings row returns 404.',
      '',
      'Writable keys (admin may write ALL of them): currency_id, timezone, tax_mode, tax_percentage,',
      'shipping_origin_country_id, shipping_origin_city_id, allow_guest_checkout, marketplace_mode,',
      'vendor_marketplace_enabled, low_stock_threshold, return_window_days, and the admin-only',
      'payment_gateway + vendor_product_auto_publish (a TENANT admin gets 422 on those two).',
      'logo/favicon are NOT settings keys — they are file uploads on Modules/Tenant\'s own pipeline.',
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
