// Generates User-APIs.postman_collection.json from actual routes (Modules user-api guard)
// Run: node documentation/postman/_build_user.js
const fs = require('fs');
const path = require('path');

const JSON_HDR = { key: 'Accept', value: 'application/json' };
const CT_HDR = { key: 'Content-Type', value: 'application/json' };

function url(p, opts = {}) {
  // p: path after {{userUrl}}/v1, e.g. "auth/login" -> segments ["v1","auth","login"]
  const segs = ['v1', ...p.split('/').filter(Boolean)];
  const out = { raw: `{{userUrl}}/${segs.join('/')}`, host: ['{{userUrl}}'], path: segs };
  if (opts.query) {
    out.query = opts.query.map(([k, v, disabled]) => ({ key: k, value: v, disabled: !!disabled }));
    out.raw += '?' + opts.query.map(([k, v, d]) => d ? null : `${k}=${v}`).filter(Boolean).join('&');
  }
  if (opts.var) {
    out.variable = Object.entries(opts.var).map(([k, v]) => ({ key: k, value: v }));
  }
  return out;
}

function req(method, p, { body, headers, query, v } = {}) {
  const header = [JSON_HDR];
  let bodyObj;
  if (body !== undefined) {
    header.push(CT_HDR);
    bodyObj = { mode: 'raw', raw: typeof body === 'string' ? body : JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } };
  } else if (body === 'formdata') {
    bodyObj = { mode: 'formdata', formdata: [{ key: 'image', type: 'file' }] };
  }
  return { method, header, ...(bodyObj ? { body: bodyObj } : {}), url: url(p, { query, var: v }) };
}

function item(name, r) { return { name, request: r }; }
function folder(name, items, desc) {
  const o = { name, item: items };
  if (desc) o.description = desc;
  return o;
}

const collection = {
  info: {
    name: 'User APIs',
    description: [
      'Guard: user-api  |  Base URL: {{userUrl}}/v1  (resolves to /api/user/v1/...)',
      '',
      'Sources: Modules/Auth (user-api), Modules/User, Modules/Core, Modules/Notification,',
      'Modules/Tenant (tenant-branches), Modules/Area (public read), Modules/Currency (public read),',
      'Modules/ContactMessage, Modules/SupportTicket, Modules/Faqs (storefront read),',
      'Modules/Tax (storefront read of applicable tax rates),',
      'Modules/Brand (tenant-scoped product brands, storefront read),',
      'Modules/Category (tenant-scoped, self-referencing product categories, storefront read),',
      'Modules/Product (storefront catalog: published products only),',
      'Modules/Pricing (price-quote preview for a variant),',
      'Modules/FlashSale (storefront: active flash sales),',
      'Modules/Banner (storefront: active banners by placement),',
      'Modules/Wishlist (buyer-surface: per-user saved variants),',
      'Modules/Cart (buyer-surface: server-priced cart + coupon/shipping).',
      '',
      'Auth: bearer token via {{userToken}}. Public endpoints (auth/login, forgot-password,',
      'reset-password, social-login, configs, tags, colors, area/countries|states|cities,',
      'currencies, tenant-branches) do not require a token.',
      '',
      'Note: identity accepts email OR phone (phone is auto-merged into identity).',
      'Verification & phone-change endpoints are registered but currently return 404 (disabled).',
      '',
      'Scope: remaining e-commerce modules (auditlogs, banners, carts, cms, coupons,',
      'orders, reviews, wishlists, ...) ship scaffolded apiResource CRUD stubs under user-api.',
      'They are intentionally NOT included here because they have no wired controllers/',
      'Form Requests yet and return errors. They will be added once each module is implemented.',
      'Product and Pricing ARE included (implemented).'
    ].join('\n'),
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
  },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{userToken}}', type: 'string' }] },
  item: [
    folder('Auth', [
      item('Login', req('POST', 'auth/login', { body: { identity: '{{userEmail}}', password: '{{userPassword}}' } })),
      item('Refresh Token', req('POST', 'auth/token/refresh')),
      item('Logout', req('DELETE', 'auth/logout')),
      item('Verify Phone / Email (disabled)', req('POST', 'auth/verification/verify', { body: { code: '' } })),
      item('Resend Verification (disabled)', req('POST', 'auth/verification/resend')),
      item('Forgot Password', req('POST', 'auth/forgot-password', { body: { identity: '{{userEmail}}' } })),
      item('Resend Forgot Password Code', req('POST', 'auth/forgot-password/resend-code', { body: { identity: '{{userEmail}}' } })),
      item('Verify Reset Password Code', req('POST', 'auth/reset-password/verify-code', { body: { identity: '{{userEmail}}', code: '' } })),
      item('Reset Password', req('POST', 'auth/reset-password', { body: { identity: '{{userEmail}}', code: '', password: '', password_confirmation: '' } })),
      item('Change Password', req('POST', 'auth/change-password', { body: { old_password: '', password: '', password_confirmation: '' } })),
      item('Phone Change - Request OTP (disabled)', req('POST', 'auth/phone/change/request', { body: { phone: '' } })),
      item('Phone Change - Confirm (disabled)', req('POST', 'auth/phone/change/confirm', { body: { code: '' } })),
      item('Social Login', req('POST', 'auth/social-login', { body: { provider: 'google', provider_token: '', phone: '' } })),
      item('Social Redirect', req('GET', 'auth/social/:provider/redirect', { v: { provider: 'google' } })),
      item('Social Callback', req('GET', 'auth/social/:provider/callback', { v: { provider: 'google' } })),
      item('Update FCM Token', req('POST', 'me/update-fcm-token', { body: { token: '', device_id: '' } })),
      item('Delete Account', req('DELETE', 'me/account'))
    ]),
    folder('My Profile (Me)', [
      item('Get My Profile', req('GET', 'me/get')),
      item('Update Profile', req('POST', 'me/update', { body: { name: '', phone: '+1234567890' } })),
      item('Update Profile Image', req('POST', 'me/update-image', { body: 'formdata' })),
      item('Update Language', req('POST', 'me/update-language', { body: { language: 'en' } }))
    ], 'auth:user-api protected. Fields: UpdateUserRequest{name,phone}, UpdateUserImageRequest{image}, UpdateUserLanguageRequest{language}.'),
    folder('Notifications', [
      item('List Notifications', req('GET', 'notifications', { query: [['read', '', true], ['channel', '', true], ['status', '', true], ['search', '', true], ['per_page', '20', false]] })),
      item('Get Notification', req('GET', 'notifications/:id', { v: { id: '1' } })),
      item('Mark as Read', req('POST', 'notifications/:id/mark-as-read', { v: { id: '1' } })),
      item('Mark All as Read', req('POST', 'notifications/mark-all-as-read')),
      item('List Topics', req('GET', 'notifications/topics', { query: [['type', '', true], ['search', '', true]] })),
      item('List Subscriptions', req('GET', 'notifications/subscriptions')),
      item('Subscribe to Topic', req('POST', 'notifications/topics/subscribe', { body: { topic_key: '', channels: ['database'] } })),
      item('Unsubscribe from Topic', req('POST', 'notifications/topics/unsubscribe', { body: { topic_key: '' } }))
    ], 'The customer\'s OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:user-api is the complete authorization story. Another recipient\'s notification id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Topics are the active, subscribable catalog; subscribe accepts an optional channels[] override, and both subscribe/unsubscribe are idempotent (the response reports was_already_subscribed / was_subscribed).'),
    folder('Contact & Support', [
      item('List My Contact Messages', req('GET', 'contact-messages')),
      item('Submit Contact Message', req('POST', 'contact-messages', { body: { name: '', phone: '', message: '', email: '', subject: '' } })),
      item('Get My Contact Message', req('GET', 'contact-messages/:id', { v: { id: '1' } })),
      item('List My Support Tickets', req('GET', 'support-tickets')),
      item('Create Support Ticket', req('POST', 'support-tickets', { body: { subject: '', description: '', priority: 2 }, headers: [] })),
      item('Get My Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Generate Presigned Upload (single)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', file_name: 'photo.png', file_type: 'image/png' } })),
      item('Generate Presigned Upload (batch)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', files: [{ file_name: 'a.png', file_type: 'image/png' }, { file_name: 'b.jpg', file_type: 'image/jpeg' }] } }))
    ], [
      'Authenticated (auth:user-api). Users can only see their own contact messages / support tickets',
      '(cross-owner access returns 404, never 403). SupportTicket priority int enum: 1=low, 2=normal,',
      '3=high, 4=urgent. Support ticket image is multipart — switch Content-Type to multipart/form-data',
      'and add an `image` file field when uploading.',
      '',
      'Presigned Upload REQUIRES auth:user-api — guest access was REMOVED (REQ-022-005), because a',
      'presigned URL grants real S3 write access and incurs storage cost. An unauthenticated call',
      'returns 401. Unlike the admin/tenant/vendor surfaces there is no extra permission key: any',
      'authenticated customer may generate URLs.',
      '',
      'upload_group_uuid must be a valid UUID; model must be in ModelRegistry::getSupportedModels().',
      'Single via file_name/file_type, batch via files[] — a batch shares ONE expiry across every URL,',
      'and expires_at is exactly the deadline the URL is signed for. PUT the bytes to upload_url with',
      'the same Content-Type, then persist the returned s3_key.'
    ].join('\n')),
    folder('FAQs (storefront)', [
      item('List FAQs', req('GET', 'faqs')),
      item('List FAQ Categories', req('GET', 'faq-categories')),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to FAQs scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending.'),
    folder('Taxes (storefront)', [
      item('List Taxes', req('GET', 'taxes')),
      item('Get Tax', req('GET', 'taxes/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to tax rates scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used to display applicable tax (e.g. VAT) on product and checkout screens.'),
    folder('Brands (storefront)', [
      item('List Brands', req('GET', 'brands')),
      item('Get Brand', req('GET', 'brands/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to brands scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending. Exposes id, name, slug, description, image_url, website_url, sort_order.'),
    folder('Categories (storefront)', [
      item('List Categories', req('GET', 'category/categories', { query: [['search', '', true], ['parentId', '', true]] })),
      item('Category Tree', req('GET', 'category/categories/tree')),
      item('Get Category', req('GET', 'category/categories/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to categories scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Self-referencing via parent_id. tree returns the nested subtree (any depth) for the authenticated tenant\'s active categories.'),
    folder('Products (storefront)', [
      item('List Products', req('GET', 'product/products', { query: [['search', '', true], ['categoryId', '', true], ['brandId', '', true], ['vendorId', '', true], ['minPrice', '', true], ['maxPrice', '', true], ['inStock', '', true], ['sort', '', true], ['per_page', '12', false]] })),
      item('Get Product by Slug', req('GET', 'product/products/:slug', { v: { slug: 'product-slug' } }))
    ], 'Storefront read-only product browsing scoped to the authenticated user\'s tenant_id and PUBLISHED products only (active + published + has active priced variant). Cross-tenant, inactive, or unpublished access returns 404, never 403. show resolves by slug (not id). Loaded relations: translations, brand, categories, images, variants (with attributeValues.attribute). sort ∈ relevance|price_asc|price_desc|newest|popular.'),
    folder('Pricing (price-quote preview)', [
      item('Get Variant Price Quote', req('GET', 'products/:variant/price-quote', { v: { variant: '1' }, query: [['quantity', '1', false], ['coupon_code', '', true]] }))
    ], 'Public, tenant-scoped display/cart quote preview for a single variant. Tenant resolved via auth guard OR X-Tenant-ID header for guests. Only quantity and coupon_code are trusted client inputs. Guests (or authenticated users without a coupon) get the display quote (base + price-list + flash sale, no tax/coupon). Authenticated users WITH a coupon_code get the full cart quote (6-stage pipeline incl. tax + coupon). Unpublished / wrong-tenant variant → 404.'),
    folder('Flash Sales (storefront)', [
      item('Active Flash Sales', req('GET', 'flash-sales/active'))
    ], 'Storefront read of the tenant\'s currently ACTIVE flash sales (with their discounted variants). Scoped to the authenticated user\'s tenant_id (resolved from auth, never the body). Cross-tenant or inactive access returns 404, never 403.'),
    folder('Banners (storefront)', [
      item('Banners by Placement', req('GET', 'banners/:placement', { v: { placement: 'homepage_hero' } }))
    ], 'Storefront read of active banners for a single placement on the authenticated tenant. placement is the BannerPlacement machine key (homepage_hero, homepage_promo, category_top, product_page_side, popup, sidebar_sticky). Scoped to the authenticated user\'s tenant_id (resolved from auth, never the body). Returns only banners where is_active=1 and (starts_at/ends_at are null or current time falls within the window).'),
    folder('Wishlist (buyer)', [
      item('List Wishlist', req('GET', 'wishlist', { query: [['tenant_id', '', true]] })),
      item('Add Item to Wishlist', req('POST', 'wishlist/items', { body: { variant_id: '1' } })),
      item('Remove Item from Wishlist', req('DELETE', 'wishlist/items/:variantId', { v: { variantId: '1' } })),
      item('Move Item to Cart', req('POST', 'wishlist/items/:variantId/move-to-cart', { v: { variantId: '1' } }))
    ], 'Authenticated (auth:user-api). Per-buyer wishlist saved for the tenant resolved from the X-Tenant-Id header (or ?tenant_id query param), NEVER the body — set the X-Tenant-Id header on every request. index returns the wishlist with items and an availability badge per item (422 when tenant unresolved). store is idempotent: returns 201 when newly added, 200 when already saved. StoreWishlistItemRequest: variant_id (required, exists in product_variants). destroy removes by variantId (404 when not in wishlist). move-to-cart moves a single item (qty=1) to the buyer\'s cart — 404 when not in wishlist, 422 when the variant is unavailable or the cart call fails.'),
    folder('Cart (buyer)', [
      item('View Cart', req('GET', 'cart', { query: [['tenant_id', '', true]] })),
      item('Add Cart Item', req('POST', 'cart/items', { body: { variant_id: '1', quantity: '1' } })),
      item('Update Cart Item', req('PUT', 'cart/items/:itemId', { v: { itemId: '1' }, body: { quantity: '1' } })),
      item('Remove Cart Item', req('DELETE', 'cart/items/:itemId', { v: { itemId: '1' } })),
      item('Apply Coupon', req('POST', 'cart/coupon', { body: { code: '' } })),
      item('Remove Coupon', req('DELETE', 'cart/coupon')),
      item('Apply Gift Card', req('POST', 'cart/gift-cards', { body: { code: '{{giftCardCode}}', requested_amount: '25.00' } })),
      item('Remove Gift Card', req('DELETE', 'cart/gift-cards/:applicationId', { v: { applicationId: '1' } })),
      item('Shipping Estimate', req('POST', 'cart/shipping-estimate', { body: { address: { country: 'US', region: 'CA', city: '', postal_code: '' } } }))
    ], 'Authenticated (auth:user-api). Server-priced cart for the tenant resolved from the X-Tenant-Id header (or ?tenant_id query), NEVER the body — set the X-Tenant-Id header on every request (422 tenant-missing when unresolved). index returns the active cart with server-computed totals. Add: StoreCartItemRequest{variant_id (exists), quantity (int >= 1)}; returns 201 when newly added or 200 when the variant was already in the cart (quantity merged; a meta.adjustment block is returned when stock capped the requested quantity). Update: UpdateCartItemRequest{quantity (int >= 0)} — quantity=0 is the explicit remove-via-update path (returns removed message, null item). destroy removes a line by itemId (404 when not owned by the buyer / wrong tenant — never 403). applyCoupon/removeCoupon: ApplyCouponRequest{code (string, max 64)} — returns 422 coupon-unavailable when the Coupons module is not wired. shippingEstimate: ShippingEstimateRequest{address{country (max 4), region (max 120), city?, postal_code?}} — returns available shipping methods or 422 shipping-unavailable.'),
    folder('Gift Cards', [
      item('Validate Gift Card', req('POST', 'gift-cards/validate', { body: { code: '{{giftCardCode}}', currency_code: 'EGP' } })),
      item('Claim Gift Card', req('POST', 'gift-cards/claim', { body: { code: '{{giftCardCode}}' } })),
      item('My Gift Cards', req('GET', 'gift-cards')),
      item('Gift Card Detail', req('GET', 'gift-cards/:publicId', { v: { publicId: '{{giftCardPublicId}}' } }))
    ], 'Bearer codes are accepted only in POST bodies. Responses are masked and tenant scoped.'),
    folder('Storefront / Catalog (public)', [
      item('List Tenant Branches', req('GET', 'tenant-branches')),
      item('Branches by Tenant', req('GET', 'tenant-branches/tenant/:tenantId', { v: { tenantId: '1' } })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('List Countries', req('GET', 'area/countries', { query: [['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } })),
      item('List Currencies', req('GET', 'currencies')),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } })),
      item('App Configs', req('GET', 'configs')),
      item('Web Configs', req('GET', 'configs/web')),
      item('Mobile Configs', req('GET', 'configs/mobile')),
      item('Terms', req('GET', 'configs/terms')),
      item('List Tags', req('GET', 'tags')),
      item('List Colors', req('GET', 'colors'))
    ], [
      'Public read endpoints (no token). Useful for storefront discovery, geolocation lookups,',
      'and shared config.',
      '',
      'Core reads (configs / tags / colors) are platform-wide reference data — NOT tenant-scoped —',
      'so they return the same set on every surface. Configs: index returns general + contacts +',
      'client_mobile; /web returns general + contacts; /mobile adds client_mobile; /terms returns the',
      'localized privacy_policy / terms_of_services / cancellation_policy trio for the current locale.',
      'Colors expose a translatable title per locale plus a code swatch.',
      '',
      'NOTE: presigned uploads are NOT public — see Contact & Support (auth:user-api required).'
    ].join('\n'))
  ]
};

const out = JSON.stringify(collection, null, 2);
fs.writeFileSync(path.join(__dirname, 'User APIs.postman_collection.json'), out + '\n');
console.log('User collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
