// Generates Vendor-APIs.postman_collection.json from actual routes (vendor-api guard)
// Run: node documentation/postman/_build_vendor.cjs
const fs = require('fs');
const path = require('path');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{vendorUrl}}/${segs.join('/')}`, host: ['{{vendorUrl}}'], path: segs };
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
const docFile = [{ key: 'path', type: 'file', src: [] }];
const importFile = [{ key: 'file', type: 'file', src: [] }];

const collection = {
  info: {
    name: 'Vendor APIs',
    description: [
      'Guard: vendor-api  |  Base URL: {{vendorUrl}}/v1  (resolves to /api/vendor/v1/...)',
      '',
      'Actor: vendor-admin (staff of a single global vendor organization). Sources: Modules/Auth',
      '(vendor auth + OTP reset + profile + FCM + account), Modules/VendorAdmin (staff/roles/permissions),',
      'Modules/Vendor (org profile, addresses, documents, payout accounts),',
      'Modules/Core (platform-wide colors/tags/storefront config + presigned uploads),',
      'Modules/Area (read-only geography reference data),',
      'Modules/Currency (read-only pricing/FX context), Modules/Faqs (read-only),',
      'Modules/Tax (read-only tax rates), Modules/Brand (read-only product brands),',
      'Modules/Category (read-only, self-referencing product categories),',
      'Modules/Product (vendor-owned catalog, dual-scoped vendor_id + tenant_id),',
      'Modules/Pricing (vendor-owned product prices, dual-scoped),',
      'Modules/Inventory (vendor-owned balances + adjustments, dual-scoped),',
      'Modules/Notification (the vendor admin\'s own inbox + topic subscriptions).',
      '',
      'Auth: bearer token via {{vendorToken}}.',
      '',
      'Field notes: login uses `identity` (email or username); reset/verify use `code`;',
      'change-password uses `old_password` + `password`/`password_confirmation`. Every query is',
      'force-scoped to the authenticated vendor admin\'s vendor_id (resolved from auth context, never',
      'the body) — cross-vendor access returns 404, never 403. Documents default to `pending` (status',
      'is admin-only); payout `is_verified` is admin-only; payout `external_account_reference` is masked',
      'in list responses and full on single `show`.'
    ].join('\n'),
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
  },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{vendorToken}}', type: 'string' }] },
  item: [
    folder('Auth', [
      item('Login', req('POST', 'auth/login', { body: { identity: '{{vendorEmail}}', password: '{{vendorPassword}}' } })),
      item('Logout', req('POST', 'auth/logout')),
      item('Refresh Token', req('POST', 'auth/refresh-token')),
      item('Get Info', req('GET', 'auth/get-info')),
      item('Update Info', req('POST', 'auth/update-info', { body: { name: '', email: '', password: '', password_confirmation: '' } })),
      item('Change Password', req('POST', 'me/change-password', { body: { old_password: '{{vendorPassword}}', password: '{{vendorNewPassword}}', password_confirmation: '{{vendorNewPassword}}' } })),
      item('Update FCM Token', req('POST', 'me/update-fcm-token', { body: { token: '' } })),
      item('Delete Account', req('DELETE', 'me/account')),
      item('Forgot Password', req('POST', 'forgot-password', { body: { email: '{{vendorEmail}}' } })),
      item('Resend OTP Code', req('POST', 'resend-otp-code', { body: { email: '{{vendorEmail}}' } })),
      item('Verify OTP Code', req('POST', 'verify-otp-code', { body: { email: '{{vendorEmail}}', code: '' } })),
      item('Reset Password', req('POST', 'reset-password', { body: { email: '{{vendorEmail}}', code: '', password: '', password_confirmation: '' } }))
    ], 'Vendor-admin authentication, password reset (OTP), profile, FCM, and account management against the vendor-api JWT guard (VendorAdmin model).'),
    folder('Permissions & Vendor Roles', [
      item('List Permissions', req('GET', 'permissions')),
      item('List Vendor Roles', req('GET', 'vendor-roles')),
      item('Vendor Roles Dropdown', req('GET', 'vendor-roles/list-dropdown')),
      item('Get Vendor Role', req('GET', 'vendor-roles/:id', { v: { id: '1' } }))
    ]),
    folder('Vendor Staff', [
      item('List Vendor Staff', req('GET', 'vendor-staff', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Get Vendor Staff', req('GET', 'vendor-staff/:id', { v: { id: '1' } })),
      item('Create Vendor Staff', req('POST', 'vendor-staff', { body: { role_id: '1', name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Update Vendor Staff', req('PUT', 'vendor-staff/:id', { v: { id: '1' }, body: { role_id: '1', name: '', email: '', phone: '', is_active: '1', blocked: '0' } })),
      item('Delete Vendor Staff', req('DELETE', 'vendor-staff/:id', { v: { id: '1' } })),
      item('Toggle Staff Active', req('PUT', 'vendor-staff/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Vendor Staff', req('POST', 'vendor-staff/export')),
      item('Import Vendor Staff', req('POST', 'vendor-staff/import', { formdata: importFile })),
      item('Validate Import Vendor Staff', req('POST', 'vendor-staff/import/validate', { formdata: importFile }))
    ], 'Portal-scoped via vendorPermission: middleware; force-scoped to the authenticated vendor organization.'),
    folder('Vendor Org Profile', [
      item('Get My Vendor Profile', req('GET', 'vendors/me')),
      item('Update My Vendor Profile', req('PUT', 'vendors/me', { body: { 'en.name': '', 'en.description': '', phone: '+1234567890', website: '' } }))
    ], 'Self-service org profile. vendor_id resolved from auth context.'),
    folder('Vendor Addresses', [
      item('List Vendor Addresses', req('GET', 'vendor-addresses', { query: [['search', '', true], ['type', '', true], ['countryId', '', true]] })),
      item('Create Vendor Address', req('POST', 'vendor-addresses', { body: { type: '3', country_id: '1', state_id: '1', city_id: '1', line1: '', line2: '', postal_code: '', phone: '' } })),
      item('Update Vendor Address', req('PUT', 'vendor-addresses/:id', { v: { id: '1' }, body: { type: '3', line1: '', postal_code: '' } })),
      item('Delete Vendor Address', req('DELETE', 'vendor-addresses/:id', { v: { id: '1' } })),
      item('Get Vendor Address', req('GET', 'vendor-addresses/:id', { v: { id: '1' } }))
    ], 'Self-service addresses. vendor_id from auth (never body, immutable). vendor_admin_addresses are a separate 1:1 concern (vendor-admin personal addresses).'),
    folder('Vendor Documents', [
      item('List Vendor Documents', req('GET', 'vendor-documents', { query: [['search', '', true], ['type', '', true], ['status', '', true]] })),
      item('Upload Vendor Document', req('POST', 'vendor-documents', { formdata: [{ key: 'type', value: 'trade_license', type: 'text' }, ...docFile] })),
      item('Get Vendor Document', req('GET', 'vendor-documents/:id', { v: { id: '1' } }))
    ], 'Index/show/store only. vendor_id forced from auth; status defaults to `pending` and is READ-ONLY here (admin verifies). type ∈ VendorDocumentType (trade_license|tax_certificate|bank_statement|identity_document|other). path is a file (pdf/jpg/jpeg/png/webp, max 15MB).'),
    folder('Vendor Payout Accounts', [
      item('List Vendor Payout Accounts', req('GET', 'vendor-payout-accounts', { query: [['search', '', true], ['tenantId', '', true], ['provider', '', true], ['isVerified', '', true]] })),
      item('Create Vendor Payout Account', req('POST', 'vendor-payout-accounts', { body: { tenant_id: '1', provider: 'stripe_connect', external_account_reference: 'acct_12345' } })),
      item('Get Vendor Payout Account', req('GET', 'vendor-payout-accounts/:id', { v: { id: '1' } })),
      item('Update Vendor Payout Account', req('PUT', 'vendor-payout-accounts/:id', { v: { id: '1' }, body: { provider: 'bank_transfer', external_account_reference: 'GB29NWBK60161331926819' } })),
      item('Delete Vendor Payout Account', req('DELETE', 'vendor-payout-accounts/:id', { v: { id: '1' } }))
    ], 'CRUD scoped to the auth vendor_id. is_verified stripped (admin-only); tenant_id immutable on update. UNIQUE(vendor_id, tenant_id) → 422 duplicate-account (incl. race). external_account_reference masked in lists, full on single show.'),
    folder('Core (Colors, Tags, Config, Uploads)', [
      item('List Colors', req('GET', 'colors', { query: [['title', '', true], ['code', '', true]] })),
      item('Get Color', req('GET', 'colors/:id', { v: { id: '1' } })),
      item('List Tags', req('GET', 'tags')),
      item('Storefront Configs', req('GET', 'configs')),
      item('Generate Presigned Upload (single)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', file_name: 'photo.png', file_type: 'image/png' } })),
      item('Generate Presigned Upload (batch)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', files: [{ file_name: 'a.png', file_type: 'image/png' }, { file_name: 'b.jpg', file_type: 'image/jpeg' }] } }))
    ], [
      'Vendor surface added in 062-core-vendor-surface. Unlike most vendor folders, Core is',
      'platform-wide reference data — Colors/Tags/CoreConfig are NOT tenant- or vendor-scoped,',
      'so the vendor sees the same set every surface sees and no tenant filtering applies.',
      'Every route is auth:vendor-api + vendorPermission:<key>.',
      '',
      'Colors: read-only, translatable (title per locale) + code swatch. vendor.colors.show.',
      'Tags: read-only list. vendor.tags.show.',
      'Configs: vendor.configs.show — returns ONLY the general + contacts sections',
      '(getWebClientConfigs). credentials / mobile / terms sections never leak here.',
      '',
      'Presigned Upload: vendor.uploads.generate. Same payload + response shape as the',
      'admin/tenant/user surfaces (single via file_name/file_type, batch via files[], one shared',
      'expiry per batch). model must be in ModelRegistry::getSupportedModels(). NOTE: the S3 key',
      'currently reuses the generic shape — vendor-scoped key namespacing (vendors/{vendorId}/...)',
      'is a deferred follow-up per the 062 spec Clarifications.'
    ].join('\n')),
    folder('Geo / Areas (read-only)', [
      item('List Countries', req('GET', 'area/countries', { query: [['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } }))
    ], 'Platform-wide geography reference data (countries/states/cities) — global, NOT tenant- or vendor-scoped, so there is no cross-vendor 404 rule here. Read-only: the vendor surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record. Optional filters: ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic (Accept-Language / locale middleware). config/vendor_acl.php registers vendor.{countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:vendor-api is the only gate.'),
    folder('Currencies (read-only)', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true]] })),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } }))
    ], 'Platform-level ISO 4217 reference data (global, not vendor-scoped). Read-only pricing/FX context; vendors never mutate currency rows. Non-admin surfaces force isActive=1.'),
    folder('FAQs (read-only)', [
      item('List FAQs', req('GET', 'faqs')),
      item('List FAQ Categories', req('GET', 'faq-categories')),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403.'),
    folder('Taxes (read-only)', [
      item('List Taxes', req('GET', 'taxes')),
      item('Get Tax', req('GET', 'taxes/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used for displaying tax rates on vendor product/checkout screens.'),
    folder('Brands (read-only)', [
      item('List Brands', req('GET', 'brands')),
      item('Get Brand', req('GET', 'brands/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending. Exposes id, name, slug, description, image_url, website_url, sort_order.'),
    folder('Categories (read-only)', [
      item('List Categories', req('GET', 'category/categories', { query: [['search', '', true], ['parentId', '', true]] })),
      item('Category Tree', req('GET', 'category/categories/tree')),
      item('Get Category', req('GET', 'category/categories/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Self-referencing via parent_id. tree returns the nested subtree (any depth) for the vendor\'s tenant active categories.'),
    folder('Products (vendor-owned)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['status', '', true], ['type', '', true], ['brandId', '', true], ['categoryId', '', true]] })),
      item('Get Product', req('GET', 'product/products/:id', { v: { id: '1' } })),
      item('Create Product', req('POST', 'product/products', { body: { 'en.name': '', 'ar.name': '', type: '1', sku: '', slug: '', brand_id: '', categories: [], weight: '', weight_unit: '1', sort_order: '0', is_featured: '0' } })),
      item('Update Product', req('PUT', 'product/products/:id', { v: { id: '1' }, body: { 'en.name': '', type: '1', sku: '', slug: '', brand_id: '', categories: [], sort_order: '0', is_featured: '0' } })),
      item('Submit Product for Review', req('POST', 'product/products/:id/submit-for-review', { v: { id: '1' } })),
      item('Delete Product', req('DELETE', 'product/products/:id', { v: { id: '1' } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id are stamped from auth — do NOT send them. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status is PROHIBITED on create — vendors create drafts only and submit via submit-for-review. brand_id/categories must belong to the same tenant. Permissions: vendor.products.{show,create,update,destroy}.'),
    folder('Product Prices (vendor-owned)', [
      item('List Product Prices', req('GET', 'product-prices', { query: [['variantId', '', true], ['type', '', true], ['minQty', '', true], ['active', '', true], ['priceRange', '', true], ['dateRange', '', true]] })),
      item('Get Product Price', req('GET', 'product-prices/:id', { v: { id: '1' } })),
      item('Create Product Price', req('POST', 'product-prices', { body: { variant_id: '1', type: '1', price: '0.00', min_quantity: '1', start_at: '', end_at: '' } })),
      item('Update Product Price', req('PUT', 'product-prices/:id', { v: { id: '1' }, body: { variant_id: '1', type: '1', price: '0.00', min_quantity: '1', start_at: '', end_at: '' } })),
      item('Delete Product Price', req('DELETE', 'product-prices/:id', { v: { id: '1' } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id stamped from auth — never the body. StoreProductPriceRequest: variant_id (exists), type ∈ ProductPriceType (1=regular, 2=wholesale, 3=member), price decimal(0,2) >= 0, min_quantity integer >= 1, start_at/end_at nullable dates (end >= start). Permissions: pricing.product-prices.{show,create,update,destroy}.'),
    folder('Inventory Balances (vendor)', [
      item('List Inventory Balances', req('GET', 'inventory/balances', { query: [['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). Returns balances for the vendor\'s own variants only. lowStock filters to balances at/below their threshold. Permission: inventory.balances.show. Locations and movements have NO vendor surface — tenant-managed.'),
    folder('Inventory Adjustments (vendor)', [
      item('Create Adjustment', req('POST', 'inventory/adjustments', { body: { reason: '', notes: '', items: [{ variant_id: '1', quantity_change: '0' }] } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). StoreInventoryAdjustmentRequest: reason (required, max 255), notes nullable, items[] required (min 1) — each item has variant_id (exists) and quantity_change (integer, NOT 0; positive = stock in, negative = stock out). Vendor adjustments apply immediately to the vendor\'s own variants. Permission: inventory.adjustments.create. No list/show endpoint on the vendor surface — audit trail is tenant-only.'),
    folder('Notifications', [
      item('List Notifications', req('GET', 'notifications', { query: [['read', '', true], ['channel', '', true], ['status', '', true], ['search', '', true], ['per_page', '15', false]] })),
      item('Get Notification', req('GET', 'notifications/:id', { v: { id: '1' } })),
      item('Mark as Read', req('POST', 'notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('Mark All as Read', req('POST', 'notifications/mark-all-as-read')),
      item('List Topics', req('GET', 'notifications/topics', { query: [['type', '', true], ['search', '', true]] })),
      item('List Subscriptions', req('GET', 'notifications/subscriptions')),
      item('Subscribe to Topic', req('POST', 'notifications/topics/subscribe', { body: { topic_key: '', channels: ['database'] } })),
      item('Unsubscribe from Topic', req('POST', 'notifications/topics/unsubscribe', { body: { topic_key: '' } }))
    ], 'The vendor admin\'s OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:vendor-api is the complete authorization story and there is NO vendor_acl permission key for this surface (same as the tenant-api and user-api inboxes). A VendorAdmin record is itself vendor-bound, so cross-vendor leakage is structurally impossible; another recipient\'s notification id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Platform Admins address vendor admins with user_type=4 (NotificationUserType::VENDOR_ADMIN) on POST {{adminUrl}}/v1/notifications/send-notification. FCM to vendor admins uses the single VendorAdmin.fcm_token column (there is no vendor_admin_fcm_tokens table). Topics are the active, subscribable catalog; subscribe/unsubscribe are idempotent.')
  ]
};

fs.writeFileSync(path.join(__dirname, 'Vendor APIs.postman_collection.json'), JSON.stringify(collection, null, 2) + '\n');
console.log('Vendor collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
