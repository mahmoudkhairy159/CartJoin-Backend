// Generates Vendor-APIs.postman_collection.json from actual routes (vendor-api guard)
// Run: node documentation/postman/_build_vendor.cjs
const fs = require('fs');
const path = require('path');
const productReview = require('./_product_review.cjs');
const packing = require('./_packing.cjs');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{vendorUrl}}/${segs.join('/')}`, host: ['{{vendorUrl}}'], path: segs };
  if (opts.query) out.query = opts.query.map(([k, v, d]) => ({ key: k, value: v, disabled: !!d }));
  if (opts.v) out.variable = Object.entries(opts.v).map(([k, val]) => ({ key: k, value: val }));
  return out;
}
// Vendor-portal requests are DUAL-scoped: vendor_id comes from the JWT, tenant_id from this
// header. ResolveVendorTenantMiddleware (Modules/Vendor, built in 030-vendor-audit) validates it
// against an APPROVED tenant_vendors row and 404s otherwise — so a request without it never
// reaches a controller. Pass `tenantHeader: true` on any request served by a route group that
// mounts that middleware.
const TENANT_HDR = { key: 'X-Tenant-ID', value: '{{tenantId}}' };

function req(method, p, { body, query, v, formdata, tenantHeader } = {}) {
  const header = [JSON_HDR];
  if (tenantHeader) header.push(TENANT_HDR);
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
      'Modules/Notification (the vendor admin\'s own inbox + topic subscriptions),',
      'Modules/Settings (read-only commercial terms for the active tenant workspace),',
      'Modules/Order (vendor order items fulfillment), Modules/Commission (read),',
      'Modules/Shipping (vendor shipments + labels), Modules/OrderReturn (inspect),',
      'Modules/Refund (read), Modules/Review (respond + answer questions),',
      'Modules/SettlementPayout (settlements/payouts read), Modules/Reports,',
      'Modules/Dashboard (workspace widgets).',
      '',
      'Auth: bearer token via {{vendorToken}}.',
      '',
      'WORKSPACE HEADER: routes served by a group that mounts',
      'Modules\\Vendor\\App\\Http\\Middleware\\ResolveVendorTenantMiddleware (Modules/Vendor,',
      'Modules/VendorAdmin, Modules/Settings) require X-Tenant-ID: {{tenantId}}. The middleware',
      'validates it against an APPROVED tenant_vendors row for the authenticated vendor and returns',
      '404 — never 403 — on a missing, non-numeric, unrelated, pending, suspended or rejected',
      'workspace. Requests below that carry the header are the ones known to need it; if a call 404s',
      'unexpectedly, adding the header is the first thing to check.',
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
    folder('Flash Sales (workspace)', [
      item('List Flash Sales', req('GET', 'flash-sales', { tenantHeader: true })),
      item('List Own Proposals', req('GET', 'flash-sales/:id/proposals', { tenantHeader: true, v: { id: '1' } })),
      item('Submit Vendor-Funded Proposal', req('POST', 'flash-sales/:id/proposals', { tenantHeader: true, v: { id: '1' }, body: { variant_id: 1, sale_price: '80.00', stock_limit: 20, per_buyer_limit: 2, max_markdown_per_unit: '20.00', allow_stacking: false } })),
      item('Withdraw Proposal', req('DELETE', 'flash-sales/:id/proposals/:proposalId', { tenantHeader: true, v: { id: '1', proposalId: '1' } })),
      item('View Own Flash Sale Report', req('GET', 'flash-sales/:id/report', { tenantHeader: true, v: { id: '1' } }))
    ], 'Requires an approved vendor workspace. The seller owns both the variant and the proposal. Tenant approval accepts the exact proposal revision.'),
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
      item('List Permissions', req('GET', 'permissions', { tenantHeader: true })),
      item('List Vendor Roles', req('GET', 'vendor-roles', { tenantHeader: true, query: [['search', '', true], ['permissionType', '', true], ['per_page', '10', true]] })),
      item('Vendor Roles Dropdown', req('GET', 'vendor-roles/list-dropdown', { tenantHeader: true, query: [['search', '', true], ['permissionType', '', true]] })),
      item('Get Vendor Role', req('GET', 'vendor-roles/:id', { v: { id: '1' }, tenantHeader: true })),
      item('Create Role', req('POST', 'vendor-roles', { tenantHeader: true, body: { 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Manages catalog CRUD for this vendor', 'ar.description': 'يدير عمليات الكتالوج لهذا المورد', permission_type: 'custom', permissions: ['orders.show', 'orders.update_status'] } })),
      item('Update Role', req('PUT', 'vendor-roles/:id', { tenantHeader: true, v: { id: '1' }, body: { 'en.name': 'Catalog Manager', 'ar.name': 'مدير الكتالوج', 'en.description': 'Updated description', 'ar.description': '', permission_type: 'custom', permissions: ['orders.show', 'orders.update_status'] } })),
      item('Delete Role', req('DELETE', 'vendor-roles/:id', { tenantHeader: true, v: { id: '1' } }))
    ], 'Vendor role reads plus GAP-002 writes. Guard vendor-api; permissions vendor-roles.{show,create,update,destroy} (controller constructor — the whole group needs X-Tenant-ID). VendorRole is Astrotomic-translatable (mirrors TenantRole): {locale}.name required per locale (en, ar) and unique per vendor+locale; {locale}.description nullable (3..5000). permission_type ∈ all|custom (required), permissions[] required when custom and each key must exist in the vendor ACL catalog (unknown key → 422); grant-ceiling (SEC-001) — an actor cannot author a role granting a permission they lack (403); a role with assigned staff cannot be deleted (422); cross-vendor role ids → 404, never 403. List filters: search (translated name/description), permissionType.'),
    folder('Vendor Staff', [
      item('List Vendor Staff', req('GET', 'vendor-staff', { query: [['search', '', true], ['isActive', '', true]] })),
      item('Get Vendor Staff', req('GET', 'vendor-staff/:id', { v: { id: '1' } })),
      item('Create Vendor Staff', req('POST', 'vendor-staff', { body: { role_id: '1', name: '', username: '', email: '', phone: '+1234567890', password: '', password_confirmation: '', is_active: '1', blocked: '0' } })),
      item('Update Vendor Staff', req('PUT', 'vendor-staff/:id', { v: { id: '1' }, body: { role_id: '1', name: '', email: '', phone: '', is_active: '1', blocked: '0' } })),
      item('Delete Vendor Staff', req('DELETE', 'vendor-staff/:id', { v: { id: '1' } })),
      item('Toggle Staff Active', req('PUT', 'vendor-staff/:id/toggle-is-active', { v: { id: '1' } })),
      item('Export Vendor Staff', req('GET', 'vendor-staff/export')),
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
      item('List Colors', req('GET', 'colors', { query: [['search', '', true], ['title', '', true], ['code', '', true]] })),
      item('Get Color', req('GET', 'colors/:id', { v: { id: '1' } })),
      item('List Tags', req('GET', 'tags', { query: [['search', '', true]] })),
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
      item('List Countries', req('GET', 'area/countries', { query: [['search', '', true], ['currencyId', '', true], ['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['search', '', true], ['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['search', '', true], ['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } }))
    ], 'Platform-wide geography reference data (countries/states/cities) — global, NOT tenant- or vendor-scoped, so there is no cross-vendor 404 rule here. Read-only: the vendor surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record. Countries eager-load currency and nest it on the resource (no currency_id on this surface). Optional filters: ?currencyId on countries, ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic (Accept-Language / locale middleware). config/vendor_acl.php registers vendor.{countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:vendor-api is the only gate.'),
    folder('Currencies (read-only)', [
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true], ['code', '', true]] })),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } }))
    ], 'Platform-level ISO 4217 reference data (global, not vendor-scoped). Read-only pricing/FX context; vendors never mutate currency rows. Non-admin surfaces force isActive=1.'),
    folder('FAQs (read-only)', [
      item('List FAQs', req('GET', 'faqs', { query: [['search', '', true]] })),
      item('List FAQ Categories', req('GET', 'faq-categories', { query: [['search', '', true]] })),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403.'),
    folder('Taxes (read-only)', [
      item('List Taxes', req('GET', 'taxes', { query: [['search', '', true]] })),
      item('Get Tax', req('GET', 'taxes/:id', { v: { id: '1' } }))
    ], 'Read-only access scoped to the vendor admin\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used for displaying tax rates on vendor product/checkout screens.'),
    folder('Brands (read-only)', [
      item('List Brands', req('GET', 'brands', { query: [['search', '', true]] })),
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
      item('Publication Review', req('GET', 'product/products/:id/review', { v: { id: '1' } })),
      item('Older Publication Receipts', req('GET', 'product/products/:id/review/events', { v: { id: '1' }, query: [['before_id', '', true]] })),
      item('Submit Product for Review', req('POST', 'product/products/:id/submit-for-review', { v: { id: '1' }, ...productReview })),
      item('Delete Product', req('DELETE', 'product/products/:id', { v: { id: '1' } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id are stamped from auth — do NOT send them. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status is PROHIBITED on create — vendors create drafts only and submit via submit-for-review. brand_id/categories must belong to the same tenant. Permissions: vendor.products.{show,create,update,destroy}.'),
    folder('Product Prices (vendor-owned)', [
      item('List Product Prices', req('GET', 'product-prices', { query: [['search', '', true], ['variantId', '', true], ['type', '', true], ['minQty', '', true], ['active', '', true], ['priceRange', '', true], ['dateRange', '', true]] })),
      item('Get Product Price', req('GET', 'product-prices/:id', { v: { id: '1' } })),
      item('Create Product Price', req('POST', 'product-prices', { body: { variant_id: '1', type: '1', price: '0.00', min_quantity: '1', start_at: '', end_at: '' } })),
      item('Update Product Price', req('PUT', 'product-prices/:id', { v: { id: '1' }, body: { variant_id: '1', type: '1', price: '0.00', min_quantity: '1', start_at: '', end_at: '' } })),
      item('Delete Product Price', req('DELETE', 'product-prices/:id', { v: { id: '1' } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id stamped from auth — never the body. StoreProductPriceRequest: variant_id (exists), type ∈ ProductPriceType (1=regular, 2=wholesale, 3=member), price decimal(0,2) >= 0, min_quantity integer >= 1, start_at/end_at nullable dates (end >= start). Permissions: pricing.product-prices.{show,create,update,destroy}.'),
    folder('Inventory Balances (vendor)', [
      item('List Inventory Balances', req('GET', 'inventory/balances', { query: [['search', '', true], ['variantId', '', true], ['locationId', '', true], ['lowStock', '', true]] }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). Returns balances for the vendor\'s own variants only. lowStock filters to balances at/below their threshold. Permission: inventory.balances.show. Locations and movements have NO vendor surface — tenant-managed.'),
    folder('Inventory Adjustments (vendor)', [
      item('Create Adjustment', req('POST', 'inventory/adjustments', { body: { reason: '', notes: '', items: [{ variant_id: '1', quantity_change: '0' }] } }))
    ], 'Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). StoreInventoryAdjustmentRequest: reason (required, max 255), notes nullable, items[] required (min 1) — each item has variant_id (exists) and quantity_change (integer, NOT 0; positive = stock in, negative = stock out). Vendor adjustments apply immediately to the vendor\'s own variants. Permission: inventory.adjustments.create. No list/show endpoint on the vendor surface — audit trail is tenant-only.'),
    folder('Orders', [
      item('List Orders', req('GET', 'orders', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['paymentStatus', '', true], ['shippingStatus', '', true], ['userId', '', true], ['currencyId', '', true], ['amountRange', '', true], ['dateRange', '', true]] })),
      item('Show Order', req('GET', 'orders/:id', { tenantHeader: true, v: { id: '1' } })),
      item('Update Order Status', req('PUT', 'orders/:id/status', { tenantHeader: true, v: { id: '1' }, body: { status: 'shipped', comment: 'Dispatched from warehouse' } }))
    ], [
      'Sub-order visibility: orders owned by the authenticated vendor (orders.vendor_id — one',
      'order per vendor). Responses include only the vendor\'s own order items and are PII-redacted',
      '(no customer email/phone). Guard vendor-api; permissions orders.show (index/show),',
      'orders.update_status (PUT).',
      '',
      'Line-item redaction is enforced in the QUERY (OrderService::listForVendor/findOneForVendor',
      'eager-load items constrained to vendor_id = caller), so on a multi-vendor order a sibling',
      'vendor\'s lines are never fetched, let alone serialized. Treat `items[]` as YOUR SLICE of the',
      'order: the order-level money fields (subtotal, tax_total, shipping_total, grand_total) still',
      'describe that whole child order, so do not expect items[] to sum to them.',
      '',
      'UpdateOrderStatusRequest: status is a STRING enum — pending|confirmed|processing|shipped|',
      'delivered|cancelled|refund_requested|refunded — plus nullable comment (max 500).',
      'Transitions are forward-only and a vendor cannot cancel an order past processing.',
      'Ownership is decided by orders.vendor_id, stamped at checkout from the vendor group',
      '(2026-09-05 — no longer derived through order_items / a live join to products, so a later',
      'vendor reassignment or product deletion cannot retroactively grant or revoke access); the',
      'resource exposes vendor_id. A non-owned order returns 404, never 403.',
      '',
      'List filters (OrderFilter): search (order_number/coupon_code/user name-email-phone/tenant),',
      'status, paymentStatus (pending|awaiting_confirmation|pending_approval|paid|failed|refunded|',
      'partial_refund), shippingStatus (pending|processing|shipped|delivered|returned), userId,',
      'currencyId, amountRange[min,max], dateRange[min,max]. per_page is NOT honored here —',
      'the page size is fixed at 15.',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved (wrong/unapproved workspace → 404, never 403).'
    ].join('\n')),
    folder('Commissions', [
      item('List Commissions', req('GET', 'commissions', { tenantHeader: true, query: [['search', '', true], ['orderId', '', true], ['orderItemId', '', true], ['currencyId', '', true], ['status', '', true], ['resolutionSource', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', false]] })),
      item('Show Commission', req('GET', 'commissions/:commission', { tenantHeader: true, v: { commission: '1' } })),
      item('List Commission Adjustments', req('GET', 'commission-adjustments', { tenantHeader: true, query: [['search', '', true], ['orderId', '', true], ['orderItemId', '', true], ['refundId', '', true], ['orderItemCommissionId', '', true], ['currencyId', '', true], ['type', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', false]] }))
    ], [
      'READ-ONLY vendor view of per-order-item commission rows (order_item_commissions) and',
      'their adjustments, within the active tenant workspace. There are NO write routes on this',
      'surface by construction. Guard vendor-api; permission commission.show (applied in the',
      'controller constructor, not the route file). Show eager-loads adjustments; a cross-vendor',
      'commission id → 404, never 403.',
      '',
      'status ∈ CommissionStatus ints: 1=pending, 2=available (settlement window open),',
      '3=settled (immutable), 4=reversed. resolutionSource ∈ strings: product_rule |',
      'category_rule | vendor_rule | tenant_rule | vendor_contract | platform_default |',
      'config_default. Adjustments type ∈ CommissionAdjustmentType ints: 1=refund, 2=return',
      '(both system-only), 3=correction, 4=goodwill, 5=manual. amountRange/dateRange take',
      '[min,max] pairs. NOTE: the commissions list has NO search key — only the adjustments',
      'list does. per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    packing({ folder, item, req }, 'vendor'),
    folder('Shipments', [
      item('List Shipments', req('GET', 'shipments', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['dateRange', '', true]] })),
      item('Create Shipment', req('POST', 'shipments', { tenantHeader: true, body: { order_id: '1', shipping_method_id: '1', carrier: 'DHL Express', tracking_number: 'JD0146000038771', tracking_url: 'https://track.dhl.com/JD0146000038771', status: '1' } })),
      item('Show Shipment', req('GET', 'shipments/:shipment', { tenantHeader: true, v: { shipment: '1' } })),
      item('Add Tracking', req('POST', 'shipments/:shipment/tracking', { tenantHeader: true, v: { shipment: '1' }, body: { carrier: 'DHL Express', tracking_number: 'JD0146000038771', tracking_url: 'https://track.dhl.com/JD0146000038771' } })),
      item('Add Shipment Event', req('POST', 'shipments/:shipment/events', { tenantHeader: true, v: { shipment: '1' }, body: { status: '4', description: 'Parcel picked up at origin hub', location: 'Riyadh Sorting Hub', occurred_at: '2026-08-14 10:30:00' } }))
    ], [
      'Vendor admins manage shipments for their own sub-orders (orders.vendor_id = caller',
      'in the active tenant). Guard vendor-api; permissions vendor.shipments.show',
      '(index/show), vendor.shipments.create (store), vendor.shipments.tracking,',
      'vendor.shipments.events. There is deliberately NO PUT/update route on this surface —',
      'status advances via events/tracking; full update is tenant-surface only.',
      '',
      'StoreVendorShipmentRequest: order_id (required integer — vendor must own an item in it,',
      'else 404), shipping_method_id/carrier/tracking_number/tracking_url (sometimes nullable,',
      'max 255), status sometimes int. ShipmentStatus ints: 1=pending, 2=picked, 3=packed,',
      '4=dispatched, 5=in_transit, 6=delivered, 7=returned. addEvent: status required int,',
      'description/location (max 255)/occurred_at date optional. addTracking: carrier/',
      'tracking_number/tracking_url all optional (max 255), returns a plain message (200);',
      'store/addEvent return 201.',
      '',
      'List filters are whitelisted in the controller to search (carrier/tracking_number),',
      'status (ShipmentStatus int), orderId, dateRange[min,max]. per_page is NOT honored —',
      'fixed at 15.',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved (wrong scope → 404, never 403).'
    ].join('\n')),
    folder('Shipment Labels', [
      item('List Labels', req('GET', 'shipments/:shipmentId/labels', { query: [['search', '', true]], tenantHeader: true, v: { shipmentId: '1' } })),
      item('Create Label', req('POST', 'shipments/:shipmentId/labels', { tenantHeader: true, v: { shipmentId: '1' }, formdata: [{ key: 'provider_id', value: '1', type: 'text' }, { key: 'tracking_number', value: '', type: 'text' }, { key: 'label', type: 'file', src: [] }] }))
    ], [
      'Modules/ShippingProvider vendor surface (REQ-048-001): purchase/list shipping labels',
      'for the vendor\'s own sub-order shipments. Guard vendor-api; permissions',
      'vendor.shipping-labels.show / vendor.shipping-labels.create. The list is a plain',
      'collection — not paginated, no filters.',
      '',
      'Create is multipart formdata (StoreVendorShipmentLabelRequest): provider_id (required',
      'integer, must exist in shipping_providers), optional tracking_number (max 255), and an',
      'optional label file (pdf/zpl/png/jpg/jpeg, max 10MB) for the manual path — the',
      'carrier-driven path (REQ-048-002) ignores the file fields and populates them from',
      'CarrierInterface::purchaseLabel(). Returns 201 with the label + provider.',
      '',
      'Policy gate: if the Tenant Admin has not enabled vendor_label_purchase_enabled for the',
      'provider, store returns 403 — a deliberate decision the vendor may know about. Wrong',
      'scope / unapproved workspace / foreign shipment → 404, never 403.',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Returns (RMA)', [
      item('List Returns', req('GET', 'returns', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['userId', '', true], ['refundMethod', '', true], ['dateRange', '', true], ['per_page', '15', false]] })),
      item('Show Return', req('GET', 'returns/:return', { tenantHeader: true, v: { return: '1' } })),
      item('Inspect Return', req('POST', 'returns/:return/inspect', { tenantHeader: true, v: { return: '1' }, body: { items: [{ return_item_id: '1', condition: '2', restock: '1', vendor_recommendation: '1', inspection_notes: 'Seal intact, resellable as new' }] } }))
    ], [
      'Vendor view of returns that touch the vendor\'s own lines, plus an ADVISORY inspection',
      'verdict per line (REQ-053-003). Guard vendor-api; permissions returns.show /',
      'returns.inspect. Nothing on this surface can move ReturnRequest.status — only the',
      'Tenant Admin holds that authority.',
      '',
      'ReturnStatus ints: 1=pending, 2=approved, 3=rejected, 4=received, 5=restocked,',
      '6=refunded, 7=exchanged (3/6/7 terminal). refundMethod ints: 1=original_payment,',
      '2=store_credit, 3=exchange. InspectReturnRequest: items (required, min 1) with',
      'return_item_id (required, distinct), condition ∈ ReturnItemCondition (1=new, 2=good,',
      '3=damaged, 4=unusable — only 1/2 restockable), restock (nullable boolean),',
      'vendor_recommendation (1=approve, 2=reject), inspection_notes (max 2000). Lines the',
      'vendor does not own are silently skipped; a foreign return id → 404, never 403.',
      '',
      'List filters (ReturnRequestFilter): search (return_number/reason/notes), status,',
      'orderId, userId, refundMethod, dateRange[min,max]; per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Refunds', [
      item('List Refunds', req('GET', 'refunds', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['orderId', '', true], ['paymentId', '', true], ['per_page', '15', false]] })),
      item('Show Refund', req('GET', 'refunds/:refund', { tenantHeader: true, v: { refund: '1' } }))
    ], [
      'READ-ONLY refunds that touch order items owned by the vendor, PII-redacted. Refunds',
      'are payment/tenant driven — the vendor surface exposes no writes. Guard vendor-api;',
      'permission refunds.show. A refund header on a multi-vendor order is visible, but only',
      'the vendor\'s own refund lines are included; a foreign refund id → 404, never 403.',
      '',
      'RefundStatus ints: 1=pending, 2=manual_pending, 3=succeeded, 4=failed.',
      '',
      'List filters (RefundFilter): status, orderId, paymentId — there is NO search key on',
      'this filter. per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Invoices', [
      item('List Invoices', req('GET', 'invoices', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['per_page', '15', false]] }))
    ], [
      'READ-ONLY invoice lines for products owned by the vendor, dual-scoped by the denormalized',
      'invoice_items.vendor_id (captured at issue time — survives a product later changing owner',
      'or being deleted) + the active tenant workspace. Guard vendor-api; permission invoices.show.',
      '',
      'PII redaction (structural, not conditional): the response never includes the buyer\'s email',
      'or phone — only name + shipping-region address. There is no show/pdf route on this surface;',
      'a multi-vendor invoice\'s `items` array contains ONLY this vendor\'s own lines, never a',
      'competitor\'s quantities or amounts.',
      '',
      'status is an INT enum: 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled, 6=credited,',
      '7=partially_credited.',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Reviews & Questions', [
      item('List Reviews', req('GET', 'reviews', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['productId', '', true], ['rating', '', true], ['isVerifiedPurchase', '', true], ['dateRange', '', true], ['per_page', '15', false]] })),
      item('Show Review', req('GET', 'reviews/:review', { tenantHeader: true, v: { review: '1' } })),
      item('Respond to Review', req('POST', 'reviews/:review/respond', { tenantHeader: true, v: { review: '1' }, body: { body: 'Thank you for the feedback — the sizing chart was updated this week.' } })),
      item('Answer Question', req('POST', 'questions/:question/answer', { tenantHeader: true, v: { question: '1' }, body: { answer: 'Yes — it ships with a 2-year manufacturer warranty.' } }))
    ], [
      'Reviews on the vendor\'s own products in the active workspace, exactly ONE public',
      'reply per review (REQ-071-004), and answering customer questions on own products.',
      'Guard vendor-api — note these routes are auth-only: no vendorPermission middleware is',
      'wired (vendor_acl.php registers reviews.show / reviews.respond in the catalog).',
      '',
      'VendorRespondRequest: body (required string, max 3000). VendorAnswerQuestionRequest:',
      'answer (required string, max 3000). Both resolve the target through a vendor-scoped',
      'read first (foreign id → 404, never 403) and return 201 with {id}; a second reply to',
      'the same review is rejected by the service (ReviewValidationException).',
      '',
      'ReviewStatus ints: 1=pending, 2=approved, 3=rejected, 4=hidden. ProductQuestionStatus',
      'ints: 1=pending, 2=published, 3=hidden. List filters (ReviewFilter): search',
      '(title/body/reviewer), status, productId, userId, rating (1-5), isVerifiedPurchase',
      '(bool), dateRange[min,max]; per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Settlements', [
      item('List Settlements', req('GET', 'settlements', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['currencyId', '', true], ['settlementNumber', '', true], ['periodFrom', '', true], ['periodTo', '', true], ['per_page', '15', false]] })),
      item('Show Settlement', req('GET', 'settlements/:settlement', { tenantHeader: true, v: { settlement: '1' } })),
      item('Export Statement', req('POST', 'settlements/export', { tenantHeader: true, body: { currency_id: '1', from: '2026-08-01', to: '2026-08-31' } }))
    ], [
      'READ-ONLY settlement statements for the resolved workspace (US5 / REQ-058-017). No',
      'record-mutating routes exist on this surface — export is the only POST. Guard',
      'vendor-api; permissions settlements.show / settlements.export (controller',
      'constructor). List eager-loads lines; show loads lines + payouts. Cross-scope ids →',
      '404, never 403.',
      '',
      'SettlementStatus ints: 1=generating, 2=closed, 3=approved, 4=payout_pending, 5=paid,',
      '6=disputed, 7=failed. Lines are immutable from 2=closed onward (except disputed).',
      '',
      'ExportSettlementRequest: currency_id (required integer), from (required date), to',
      '(required date, strictly after from). Dispatches ExportSettlementStatementJob on the',
      'exports queue → 202 message, no job id polling endpoint here.',
      '',
      'List filters (SettlementFilter): search (tenant name/code), status, currencyId,',
      'settlementNumber, periodFrom / periodTo (period_start >= / period_end <=), dateRange;',
      'per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Payouts', [
      item('List Payouts', req('GET', 'payouts', { tenantHeader: true, query: [['search', '', true], ['status', '', true], ['settlementId', '', true], ['currencyId', '', true], ['payoutNumber', '', true], ['transferReference', '', true], ['amountRange', '', true], ['dateRange', '', true], ['per_page', '15', false]] })),
      item('Show Payout', req('GET', 'payouts/:payout', { tenantHeader: true, v: { payout: '1' } }))
    ], [
      'READ-ONLY payout reads (US5 / REQ-058-017). Payouts are finance-driven: there is NO',
      'vendor payout-request route — vendors never create or mutate payouts. Guard',
      'vendor-api; permission payouts.show. Cross-scope ids → 404, never 403.',
      '',
      'PayoutStatus ints: 1=pending, 2=processing, 3=held, 4=paid (terminal), 5=failed,',
      '6=cancelled (terminal). Lifecycle: pending→processing|held|cancelled,',
      'processing→paid|failed, held→pending|cancelled, failed→pending (retry).',
      '',
      'List filters (PayoutFilter): search (provider/provider_reference), status,',
      'settlementId, currencyId, payoutNumber, transferReference, amountRange[min,max],',
      'dateRange; per_page honored (default 15).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Reports', [
      item('Run Report', req('GET', 'reports/:type', { tenantHeader: true, v: { type: 'revenue' }, query: [['period', 'daily', true], ['from', '2026-08-14', true], ['to', '2026-08-14', true]] })),
      item('Run Profit Report', req('GET', 'reports/:type', { tenantHeader: true, v: { type: 'profit' }, query: [['period', 'daily', true], ['from', '2026-08-14', true], ['to', '2026-08-14', true]] })),
      item('Run Refunds Report', req('GET', 'reports/:type', { tenantHeader: true, v: { type: 'refunds' }, query: [['period', 'daily', true], ['from', '2026-08-14', true], ['to', '2026-08-14', true]] })),
      item('Queue Report Export', req('POST', 'reports/:type/export', { tenantHeader: true, v: { type: 'revenue' }, query: [['period', 'daily', true], ['from', '2026-08-01', true], ['to', '2026-08-31', true]] })),
      item('Check Export Status', req('GET', 'reports/exports/:jobId', { tenantHeader: true, v: { jobId: '{{$guid}}' } })),
      item('Download Private Report Export', req('GET', 'reports/exports/:jobId/download', { tenantHeader: true, v: { jobId: '{{$guid}}' } }))
    ], [
      'Commerce analytics for the vendor\'s slice of the workspace. type ∈ revenue | orders |',
      'inventory | coupons | payments | shipping | products | users | refunds | profit',
      '(vendor-dimension generators exist for revenue/orders/inventory/products/refunds/profit;',
      'the rest are tenant-wide numbers). Guard vendor-api; permissions reports.show /',
      'reports.export — exportStatus is auth-only. Vendor scope is re-asserted against an',
      'approved tenant_vendors row → 404 otherwise.',
      '',
      'Added 2026-09-04: refunds + profit; revenue now nets refunds. Vendor attribution is the',
      'frozen order_items.vendor_id snapshot (EXISTS per order — never products.vendor_id, never',
      'payments.order_id, since a checkout payment is invoice-level). Money = bcmath strings; full',
      'definitions in documentation/modules/reports.md:',
      '- revenue (vendor scope, order level): {paid_total, refunded_total, net_revenue,',
      '  order_count} — paid_total = SUM(orders.grand_total) of the vendor\'s captured orders,',
      '  refunded_total = succeeded refunds settled in range on those orders.',
      '- refunds: {refund_count, by_status{pending|manual_pending|succeeded|failed},',
      '  by_destination{original_payment|wallet}, refunded_total, pending_total,',
      '  credit_note_count, credit_note_total} — restricted to refunds (and credit notes) whose',
      '  order carries this vendor\'s items; population is refunds CREATED in range.',
      '- profit: {gross_sales, refunds, net_sales, commission_charged, vendor_earnings,',
      '  order_count, refund_count} — commission_charged is the vendor\'s net commission',
      '  (earned + adjustments); vendor_earnings = net_sales - commission_charged.',
      '- products rows also gain `refunded`.',
      '',
      'Shared query params (validated with abort, not a FormRequest): period ∈',
      'daily|weekly|monthly (default daily; anything else → 422), from / to as YYYY-MM-DD',
      '(from defaults to today, to defaults to from; from must be <= to).',
      '',
      'Reads are served from pre-generated snapshots namespaced vendor_{vendorId}_{type}; a',
      'type with no snapshot yet returns {available:false, reason:"not_yet_available"} — not',
      'an error. Export queues ExportReportJob on the exports queue and returns {job_id}',
      '(UUID); the status endpoint 404s for an unknown job or one owned by another actor.',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Dashboard Widgets', [
      item('Get Widget', req('GET', 'dashboard/widgets/:key', { tenantHeader: true, v: { key: 'overview' }, query: [['period', 'today', true]] }))
    ], [
      'Single-widget vendor dashboard reads. key ∈ overview | sales | open_orders |',
      'low_stock | product_review (the vendor-api widget set); any other key → 404. Guard',
      'vendor-api; permission dashboard.show. WidgetRequest: optional period ∈ today|7d|30d',
      '(default today). Results are cached per (guard, actor, tenant, vendor, key, period).',
      '',
      'Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the',
      'active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must',
      'be approved.'
    ].join('\n')),
    folder('Vendor Staff Invites', [
      item('List Invites', req('GET', 'vendor-staff/invites', { tenantHeader: true, query: [['search', '', true], ['roleId', '', true], ['per_page', '15', false]] })),
      item('Invite Staff', req('POST', 'vendor-staff/invites', { tenantHeader: true, body: { email: 'new.staff@example.com', role_id: '1' } })),
      item('Accept Invite', req('POST', 'vendor-staff/invites/accept', { body: { token: '', name: 'Jane Doe', password: 'Str0ng!Pass1', password_confirmation: 'Str0ng!Pass1' } })),
      item('Resend Invite', req('POST', 'vendor-staff/invites/:id/resend', { tenantHeader: true, v: { id: '1' } })),
      item('Revoke Invite', req('DELETE', 'vendor-staff/invites/:id', { tenantHeader: true, v: { id: '1' } }))
    ], [
      'GAP-001 vendor-team invitation flow, separate from direct staff CRUD. Guard',
      'vendor-api; permissions vendor-staff.show (list), vendor-staff.create (invite/resend),',
      'vendor-staff.destroy (revoke). Invites carry no status enum — lifecycle is timestamps:',
      'expires_at / accepted_at / revoked_at.',
      '',
      'InviteStaff (StoreVendorAdminInviteRequest): email (required, max 255), role_id',
      '(optional — must belong to the acting vendor). Already-staff email → 422. Accept is',
      'the ONLY unauthenticated action: send it WITHOUT the bearer token (the tenant-header',
      'middleware defers for unauthenticated callers). AcceptVendorAdminInviteRequest: token',
      '(from the email), name (min 3, max 255), password (min 8, max 256, upper+lower+digit+',
      'symbol, confirmed). The recipient chooses their own password — never set by the',
      'inviter. Resend/revoke on another vendor\'s invite → 404, never 403.',
      '',
      'List filters (VendorAdminInviteFilter via controller whitelist): search (email),',
      'roleId; per_page honored (default 15).',
      '',
      'All authenticated actions are vendor-scoped to the acting admin\'s organization; the',
      'workspace header rules above apply to them.'
    ].join('\n')),
    folder('Notifications', [
      item('List Notifications', req('GET', 'notifications', { query: [['read', '', true], ['channel', '', true], ['status', '', true], ['search', '', true], ['per_page', '15', false]] })),
      item('Get Notification', req('GET', 'notifications/:id', { v: { id: '1' } })),
      item('Mark as Read', req('POST', 'notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('Mark All as Read', req('POST', 'notifications/mark-all-as-read')),
      item('List Topics', req('GET', 'notifications/topics', { query: [['type', '', true], ['search', '', true]] })),
      item('List Subscriptions', req('GET', 'notifications/subscriptions')),
      item('Subscribe to Topic', req('POST', 'notifications/topics/subscribe', { body: { topic_key: '', channels: ['database'] } })),
      item('Unsubscribe from Topic', req('POST', 'notifications/topics/unsubscribe', { body: { topic_key: '' } }))
    ], 'The vendor admin\'s OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:vendor-api is the complete authorization story and there is NO vendor_acl permission key for this surface (same as the tenant-api and user-api inboxes). A VendorAdmin record is itself vendor-bound, so cross-vendor leakage is structurally impossible; another recipient\'s notification id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Platform Admins address vendor admins with user_type=4 (NotificationUserType::VENDOR_ADMIN) on POST {{adminUrl}}/v1/notifications/send-notification. FCM to vendor admins uses the single VendorAdmin.fcm_token column (there is no vendor_admin_fcm_tokens table). Topics are the active, subscribable catalog; subscribe/unsubscribe are idempotent.'),
    folder('Settings (tenant context)', [
      item('Get My Tenant Terms', req('GET', 'settings/tenant-context', { tenantHeader: true }))
    ], [
      'READ-ONLY commercial terms for the vendor\'s ACTIVE tenant workspace (Modules/Settings,',
      'REQ-032-004). Requires the X-Tenant-ID header — the whole vendor-api group runs',
      'ResolveVendorTenantMiddleware, so a missing/non-numeric header, a non-approved relationship',
      '(pending/suspended/rejected) and no relationship at all are ALL 404 with an identical body',
      '(anti-enumeration). Never 403.',
      '',
      'Returns: commission_percentage / status / status_label / approved_at from tenant_vendors;',
      'payout_accounts[] (provider, external_account_reference, is_verified) from the vendor\'s own',
      'vendor_payout_accounts rows FOR THAT WORKSPACE — an account belonging to another tenant is',
      'invisible here; and tenant_terms (currency_id, timezone, marketplace_mode,',
      'vendor_marketplace_enabled, vendor_product_auto_publish, return_window_days) from the',
      'tenant\'s settings row.',
      '',
      'NOT returned: the tenant_vendors `notes` column — that is internal admin commentary, not a',
      'term disclosed to the vendor.',
      '',
      'Note on the docs: there is no payout_schedule and no auto_publish_products column on',
      'tenant_vendors, despite what documentation/modules/settings.md used to claim. The payout',
      'dimension comes from vendor_payout_accounts and auto-publish is the tenant-level default.',
      '',
      'The same vendor reads DIFFERENT terms per workspace — switch X-Tenant-ID to switch workspace.',
      '',
      'There is no write endpoint and no settings.manage vendor permission key: vendors read their',
      'terms, only tenant/platform admins set them.',
      '',
      'Permission: vendorPermission:settings.show.'
    ].join('\n'))
  ]
};

fs.writeFileSync(path.join(__dirname, 'Vendor APIs.postman_collection.json'), JSON.stringify(collection, null, 2) + '\n');
console.log('Vendor collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
