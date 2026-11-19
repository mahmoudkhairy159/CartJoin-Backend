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

function req(method, p, { body, headers, query, v, formdata } = {}) {
  const header = [JSON_HDR, ...(headers || [])];
  let bodyObj;
  if (formdata) {
    bodyObj = { mode: 'formdata', formdata };
  } else if (body !== undefined) {
    header.push(CT_HDR);
    bodyObj = { mode: 'raw', raw: typeof body === 'string' ? body : JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } };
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
      'Modules/SupportTicket, Modules/Faqs (storefront read),',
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
      'Buyer commerce on this surface: Orders (+ cancel/pay/returns), Checkout, Payments',
      '(+ proof upload), Refunds, Returns (RMA), Shipments/tracking, Storefront (home/products/',
      'settings), Product reviews & questions, Recommendations (personalized/trending/recently',
      'viewed), Search, CMS storefront reads, Loyalty account, Wallet, Coupons/apply, Cart',
      '(wallet + loyalty-redemption application), Vendors & vendor addresses (storefront read).'
    ].join('\n'),
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
  },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{userToken}}', type: 'string' }] },
  item: [
    folder('Storefront discovery and repeat purchases', [
      item('Facets and display-price limits', req('GET', 'storefront/facets', {query: [['categoryId', '1', true], ['minRating', '4', true], ['currency_id', '1', true]]})),
      item('Stock watch status', req('GET', 'storefront/stock-watches/:variant', {v: {variant: '1'}})),
      item('Subscribe to restock inbox alert', req('PUT', 'storefront/stock-watches/:variant', {v: {variant: '1'}})),
      item('Cancel restock inbox alert', req('DELETE', 'storefront/stock-watches/:variant', {v: {variant: '1'}})),
      item('Repeat a seller order', req('PUT', 'cart/from-orders/:orderId', {v: {orderId: '1'}})),
      item('Request guest tracking proof', req('POST', 'guest/tracking/request', {body: {order_number: '{{orderNumber}}', phone: '{{purchasePhone}}'}})),
      item('Read guest shipment statuses', req('POST', 'guest/tracking', {body: {order_number: '{{orderNumber}}', phone: '{{purchasePhone}}', code: '{{guestTrackingCode}}'}})),
    ], 'Use the store host or X-Tenant-ID. Stock watch and repeat order require buyer authentication. Enter the one-time tracking code locally.'),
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
      item('Update Profile Image', req('POST', 'me/update-image', { formdata: [{ key: 'image', type: 'file', src: [] }] })),
      item('Update Language', req('POST', 'me/update-language', { body: { language: 'en' } }))
    ], 'auth:user-api protected. Fields: UpdateUserRequest{name,phone}, UpdateUserImageRequest{image}, UpdateUserLanguageRequest{language}.'),
    folder('My Addresses', [
      item('List My Addresses', req('GET', 'me/addresses', { query: [['search', '', true], ['type', '1', true], ['per_page', '15', false]] })),
      item('Create Address', req('POST', 'me/addresses', { body: { type: '1', label: 'Home', phone: '+201234567890', address: '12 Nile Street, Maadi', city_id: '1', state_id: '1', country_id: '1', postal_code: '11742', latitude: 29.9603, longitude: 31.2565 } })),
      item('Get Address', req('GET', 'me/addresses/:id', { v: { id: '1' } })),
      item('Update Address', req('PUT', 'me/addresses/:id', { v: { id: '1' }, body: { type: '1', label: 'Home — updated', phone: '+201234567890', address: '14 Nile Street, Maadi', city_id: '1', state_id: '1', country_id: '1', postal_code: '11742' } })),
      item('Delete Address', req('DELETE', 'me/addresses/:id', { v: { id: '1' } })),
      item('Set Default Billing Address', req('POST', 'me/addresses/:id/set-default-billing', { v: { id: '1' } })),
      item('Set Default Shipping Address', req('POST', 'me/addresses/:id/set-default-shipping', { v: { id: '1' } })),
      item('Update Preferences (Dark Mode)', req('POST', 'me/update-preferences', { body: { dark_mode: true } }))
    ], 'Authenticated (auth:user-api). The customer\'s self-service address book (REQ-029-001/002). Buyer-scoped endpoint: a customer only ever sees their own addresses — another customer\'s id returns 404, never 403. user_id and tenant_id are resolved from the guard context and are never accepted from the body. type int enum: 1=Home, 2=Work, 3=Other (List filter `type` takes the same int). Writes use Store/UpdateUserAddressRequest {type (enum int), label (max 100), phone (10-15 digits, optional leading +, auto-normalized), address (required on store, max 500), latitude (-90..90), longitude (-180..180), postal_code (max 20), country_id/state_id/city_id — each nullable but must form an ACTIVE Area chain country -> state -> city; a partial or mismatched chain is rejected 422}. Deleting an address clears any default pointer that referenced it; set-default-billing / set-default-shipping demote the previous default of that kind. update-preferences: UpdateUserPreferencesRequest {dark_mode (required, boolean)}.'),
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
    folder('Support', [
      item('List My Support Tickets', req('GET', 'support-tickets', { query: [['search', '', true]] })),
      item('Create Support Ticket', req('POST', 'support-tickets', { body: { subject: '', description: '', priority: 2 }, headers: [] })),
      item('Get My Support Ticket', req('GET', 'support-tickets/:id', { v: { id: '1' } })),
      item('Generate Presigned Upload (single)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', file_name: 'photo.png', file_type: 'image/png' } })),
      item('Generate Presigned Upload (batch)', req('POST', 'presigned-upload', { body: { upload_group_uuid: '{{$guid}}', model: 'User', files: [{ file_name: 'a.png', file_type: 'image/png' }, { file_name: 'b.jpg', file_type: 'image/jpeg' }] } }))
    ], [
      'Authenticated (auth:user-api). Users can only see their own support tickets',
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
      item('List FAQs', req('GET', 'faqs', { query: [['search', '', true]] })),
      item('List FAQ Categories', req('GET', 'faq-categories', { query: [['search', '', true]] })),
      item('Get FAQ', req('GET', 'faqs/:id', { v: { id: '1' } })),
      item('Get FAQ Category', req('GET', 'faq-categories/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to FAQs scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending.'),
    folder('Taxes (storefront)', [
      item('List Taxes', req('GET', 'taxes', { query: [['search', '', true]] })),
      item('Get Tax', req('GET', 'taxes/:id', { v: { id: '1' } }))
    ], 'Authenticated (auth:user-api). Storefront read access to tax rates scoped to the authenticated user\'s tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used to display applicable tax (e.g. VAT) on product and checkout screens.'),
    folder('Brands (storefront)', [
      item('List Brands', req('GET', 'brands', { query: [['search', '', true]] })),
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
      item('Get Variant Display Price', req('GET', 'products/:variant/price-quote', { v: { variant: '1' }, query: [['mode', 'display', false], ['quantity', '6', false], ['currency_id', '1', true]], description: 'Returns the eligible payable unit amount for the selected quantity and an optional display conversion.' })),
      item('Get Display Prices for Variants', req('POST', 'price-quotes/display', { body: { variant_ids: [1, 2], quantity: 1 }, description: 'Returns data.quotes for up to 50 variant IDs. Unavailable variants are omitted.' })),
      item('Get Variant Price Quote', req('GET', 'products/:variant/price-quote', { v: { variant: '1' }, query: [['quantity', '1', false], ['coupon_code', '', true]], description: 'Legacy display or cart quote shape.' }))
    ], 'Tenant-scoped quotes for guests and signed-in buyers. The server determines buyer eligibility and payable currency. Display conversions are estimates. Quote responses are private and no-store.'),
    folder('Flash Sales (storefront)', [
      item('Active Flash Sales', req('GET', 'flash-sales/active')),
      item('Upcoming Flash Sales', req('GET', 'flash-sales/upcoming')),
      item('Read Flash Sale', req('GET', 'flash-sales/:slug', { v: { slug: 'weekend-flash-sale' } })),
      item('Read Launch Reminder', req('GET', 'flash-sales/:id/reminder', { v: { id: '1' } })),
      item('Subscribe to Launch Reminder', req('PUT', 'flash-sales/:id/reminder', { v: { id: '1' } })),
      item('Unsubscribe from Launch Reminder', req('DELETE', 'flash-sales/:id/reminder', { v: { id: '1' } }))
    ], 'Public campaign reads use the resolved storefront tenant and return the exact offer variant. Launch reminders require an authenticated customer account in that tenant.'),
    folder('Banners (storefront)', [
      item('Banners by Placement', req('GET', 'banners/:placement', { v: { placement: 'homepage_hero' } })),
      item('Record Banner Impression or Click', {
        ...req('POST', 'storefront/measurement/banner-events/:banner', {
          v: { banner: '1' },
          headers: [
            { key: 'X-Tenant-ID', value: '{{tenantId}}' },
            { key: 'X-Shopping-Journey', value: '{{shoppingJourney}}' },
          ],
          body: { view_id: '{{$guid}}', placement: 'homepage_hero', event: 'impression' },
        }),
        auth: { type: 'noauth' },
        description: 'Guest measurement example. Use a current shopper-admitted X-Shopping-Journey for this tenant. To pair a click with an impression, use the same explicit view_id UUID in both requests. The event is optional and may be accepted without being recorded.',
      }),
    ], 'The signed-in placement lookup returns active tenant banners. Guests receive published banners from the public Storefront responses and can submit banner observations after granting optional measurement consent.'),
    folder('Wishlist (buyer)', [
      item('List Wishlist', req('GET', 'wishlist', { query: [['search', '', true], ['tenant_id', '', true]] })),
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
    folder('Cart / Wallet & Loyalty', [
      item('Preview Wallet Redemption', req('POST', 'cart/wallet/preview', { body: { currency_id: '1', requested_amount: '25.00', use_maximum: '0' } })),
      item('Apply Wallet to Cart', req('PUT', 'cart/wallet', { headers: [{ key: 'Idempotency-Key', value: '{{$guid}}' }], body: { currency_id: '1', requested_amount: '25.00', use_maximum: '0', policy_checksum: '{{walletPolicyChecksum}}' } })),
      item('Remove Wallet from Cart', req('DELETE', 'cart/wallet')),
      item('Preview Loyalty Redemption', req('POST', 'cart/loyalty-redemption/preview', { body: { points_requested: '500' } })),
      item('Apply Loyalty Redemption', req('PUT', 'cart/loyalty-redemption', { body: { points_requested: '500', idempotency_key: '{{$guid}}', policy_checksum: '{{loyaltyPolicyChecksum}}' } })),
      item('Remove Loyalty Redemption', req('DELETE', 'cart/loyalty-redemption'))
    ], [
      'Authenticated (auth:user-api). Store-credit (Wallet, Modules/Wallet) and loyalty-point',
      '(Modules/Cart + Loyalty) redemptions applied to the buyer\'s ACTIVE cart. Tenant is resolved',
      'from authenticated context only — tenant_id never appears in any body. All six endpoints',
      'operate on the caller\'s own cart; there is no cross-customer surface to leak.',
      '',
      'Wallet preview is side-effect-free: WalletPreviewRequest {currency_id (required int),',
      'requested_amount (money string, validated positive when use_maximum is not 1), use_maximum',
      '(0|1)}. Apply ALSO requires an Idempotency-Key request header (422 without it — pre-filled',
      'above) plus the policy_checksum echoed from the preview response; apply idempotently REPLACES',
      'any previous wallet hold. remove releases the hold idempotently (also safe when nothing is held).',
      '',
      'Loyalty: PreviewLoyaltyRedemptionRequest {points_requested (required int, min 1)}. Apply adds',
      'idempotency_key (body string, max 128) and policy_checksum (from preview) and returns 201;',
      'remove releases the reservation. preview/apply are rate-limited via the loyalty-preview /',
      'loyalty-apply throttles. Rejections surface as 422 with a machine-readable reason.'
    ].join('\n')),
    folder('Coupons', [
      item('Validate Coupon for Cart', req('POST', 'coupons/apply', { body: { code: 'SUMMER10' } }))
    ], 'Authenticated and throttled to 20 per minute. Returns eligible and reason_code from a read-only evaluation of the signed-in buyer’s cart. Use POST cart/coupon to attach an eligible code. A rejected apply returns 422 with errors.reason_code.'),
    // 079-multi-vendor-checkout (2026-09-04): the former "Orders" folder
    // (GET /orders, GET /orders/{id}, POST /orders/{id}/cancel) is REMOVED
    // — the buyer has no direct Order surface at all. Purchase history and
    // the per-vendor order breakdown live entirely under the Invoices
    // folder below (GET /invoices, GET /invoices/{id}); cancellation moved
    // to POST /invoices/{invoice}/orders/{order}/cancel.
    folder('Checkout', [
      item('Place Order (Checkout)', req('POST', 'checkout', { headers: [{ key: 'Idempotency-Key', value: '{{$guid}}' }], body: { shipping_method_id: '1', payment_method: 'cod', shipping_address: { first_name: 'John', last_name: 'Doe', phone: '+201234567890', address_line_1: '12 Nile Street', address_line_2: 'Apt 4', city: 'Cairo', state: 'Cairo', country: 'EG', postal_code: '11742' }, billing_address: { first_name: 'John', last_name: 'Doe', phone: '+201234567890', address_line_1: '12 Nile Street', city: 'Cairo', state: 'Cairo', country: 'EG', postal_code: '11742' } } }))
    ], [
      'Served by Modules/Invoice (Modules\\Invoice\\App\\Http\\Controllers\\User\\CheckoutController),',
      'which creates the umbrella invoice, vendor orders and one coupon reservation.',
      '',
      'Authenticated (auth:user-api). Converts the buyer\'s ACTIVE cart into one Order PER VENDOR',
      '(079-multi-vendor-checkout, 2026-09-04) — a single-vendor cart still produces exactly one',
      'order, the N=1 case of the same model — all issued together under ONE umbrella Invoice:',
      'cart validation -> address and shipping selection -> shared server quote ->',
      'per-seller exact allocations -> orders and invoice -> invoice-level coupon reservation -> cart clear.',
      'then payment initiation against the invoice, strictly AFTER the commit.',
      '',
      'REQUIRES an Idempotency-Key request header — without it the call is rejected 422 before any',
      'work happens; replaying the same key (same buyer + tenant) returns the ORIGINAL invoice with',
      '200 instead of 201 and never re-calls the gateway (pre-filled above).',
      '',
      'Responses: 201 (first placement) / 200 (replay) with data = {invoice: <InvoiceResource>,',
      'payment: {status, redirect_url, gateway_reference} | null}. payment.status:',
      'requires_action (navigate to redirect_url — online gateway), awaiting_confirmation +',
      'gateway_reference "proof_required" (bank transfer — upload proof via Payments folder),',
      'pending (cod), paid (zero external due — settled instantly via system_credit).',
      '422 with errors.* and NOTHING persisted for validation failures (missing key, expired or',
      'empty cart, address, stock, coupon refused). 422 with errors.payment + errors.invoice_id',
      'when payment initiation failed AFTER the invoice was committed — invoice + orders persist as',
      'issued/pending; retry via POST orders/{order}/pay (retries the whole umbrella invoice).',
      '503 with errors.invoice_id when the Payment module is unbound — same persistence rule.',
      'On success the cart is emptied; a later cancellation of a PAID child order auto-initiates',
      'a refund (see Refunds folder).',
      '',
      'CheckoutRequest: shipping_method_id (required, currently available method ID), payment_method (nullable string <= 50 —',
      'gateway provider key: cod | bank_transfer | paymob | paymob_apple_pay (enrolled express method); omit for the tenant\'s default gateway),',
      'quoted_shipping_cost (optional raw rate), quote_revision (optional revision from the selected shipping quote),',
      'shipping_address (required object: first_name, last_name, phone, address_line_1,',
      'address_line_2?, city, state?, country (ISO-2), postal_code?), billing_address (optional;',
      'identical shape, its fields required_with it — omit it to reuse the shipping address).',
      'tenant/user identity comes from the guard, never the body; totals are never accepted from',
      'the client.'
    ].join('\n')),
    folder('Payments', [
      item('List Payment Methods', req('GET', 'payment/methods')),
      item('List My Payments', req('GET', 'payments', { query: [['search', '', true], ['status', 'paid', true], ['orderId', '', true], ['provider', 'paymob', true], ['per_page', '15', false]] })),
      item('Show Payment', req('GET', 'payments/:payment', { v: { payment: '1' } })),
      item('Pay Order', req('POST', 'orders/:order/pay', { v: { order: '1' }, body: { payment_gateway: 'paymob' } })),
      item('Simulate Test Payment (local/testing only)', req('POST', 'payments/:payment/simulate', { v: { payment: '1' }, body: { event_id: '{{$guid}}', outcome: 'succeeded' } })),
      item('Confirm Dispatched Test Refund (local/testing only)', req('POST', 'payments/:payment/refunds/:refund/refund-simulate', { v: { payment: '1', refund: '1' }, body: { event_id: '{{$guid}}', outcome: 'succeeded' } })),
      item('Upload Payment Proof', req('POST', 'payments/:payment/proof', { v: { payment: '1' }, formdata: [{ key: 'proof', type: 'file', src: [] }] }))
    ], [
      'Authenticated (auth:user-api). Customer payments: which methods the storefront accepts,',
      'starting (or restarting) payment for one of the caller\'s own orders, and uploading bank-',
      'transfer proof. A checkout-originated payment targets the umbrella invoice (order_id NULL,',
      'invoice_id set). Payments carry no user_id — ownership is derived through the order OR the',
      'invoice (order.user_id OR invoice.user_id), so a buyer only ever sees their own payments:',
      'another customer\'s payment id returns 404, never 403. A customer never creates/edits/deletes',
      'payment rows directly (no apiResource).',
      '',
      'methods returns the tenant\'s enabled gateways as {provider, label, sort_order}; the tenant',
      'comes from the authenticated claim and an X-Tenant-ID header can never override it.',
      'pay: InitiateOrderPaymentRequest {payment_gateway (nullable; one of cod|bank_transfer|paymob',
      '— omit to fall back to the tenant\'s lowest-sort_order default; system_credit is excluded from',
      'selectable values)}; responds {status, redirect_url, gateway_reference}.',
      '',
      'payment status enum (STRING): pending|awaiting_confirmation|pending_approval|paid|failed|',
      'refunded|partial_refund. Filters (PaymentFilter): search, status, orderId, provider;',
      'userId/tenantId are force-applied; per_page is read.',
      '',
      'proof: multipart/form-data with a `proof` file field (jpg,jpeg,png,webp,pdf; max 5MB).',
      'Bank-transfer payments only; moves the payment to awaiting_confirmation / pending_approval.'
    ].join('\n')),
    folder('Refunds', [
      item('List My Refunds', req('GET', 'refunds', { query: [['search', '', true], ['status', '1', true], ['orderId', '', true], ['paymentId', '', true], ['per_page', '15', false]] })),
      item('Show Refund', req('GET', 'refunds/:refund', { v: { refund: '1' } }))
    ], 'Authenticated (auth:user-api), read-only. Refunds derived through order ownership — refunds carry no user_id of their own, so a customer only ever sees refunds on their own orders: another customer\'s refund id returns 404, never 403. Tenant comes from the authenticated claim, never the body. RefundStatus int enum: 1=pending, 2=manual_pending, 3=succeeded, 4=failed. Filters (RefundFilter): search (provider_refund_id / reason / failure_reason + related order/payment/tenant strings), status (int), orderId, paymentId; tenantId is force-applied. per_page is read. show includes the refund\'s items.'),
    folder('Invoices', [
      item('List My Invoices', req('GET', 'invoices', { query: [['search', '', true], ['status', '', true], ['per_page', '15', false]] })),
      item('Show My Invoice', req('GET', 'invoices/:invoice', { v: { invoice: '1' } })),
      item('Download Invoice PDF', req('GET', 'invoices/:invoice/pdf', { v: { invoice: '1' } })),
      item('Cancel Order on Invoice', req('POST', 'invoices/:invoice/orders/:order/cancel', { v: { invoice: '1', order: '1' }, body: { reason: 'Changed my mind' } })),
      item('List My Credit Notes', req('GET', 'credit-notes', { query: [['search', '', true]] })),
    ], [
      'Authenticated (auth:user-api), read-only except for the order-cancel action. Own',
      'invoices/credit notes only (invoices.user_id = auth.id; a credit note is scoped through its',
      'owning invoice) — another customer\'s id returns 404, never 403. Invoices are auto-ISSUED at',
      'checkout time (079-multi-vendor-checkout, 2026-09-04 — moved from post-payment issuance) and',
      'are never created directly from this surface.',
      '',
      'This is the buyer\'s ONLY purchase surface — Modules/Order\'s GET /orders, GET /orders/{id},',
      'and POST /orders/{id}/cancel were REMOVED. BOTH list and show return the per-vendor order',
      'breakdown nested under `orders[]` (id, order_number, status, status_label, shipping_status,',
      'subtotal, tax_total, shipping_total, grand_total per order) — there is no standalone order',
      'resource on this guard, so these ids are what every order-scoped buyer action keys off:',
      'the cancel action below, OrderReturn\'s orders/{order}/returns, and shipment tracking.',
      '(`orders[]` on the LIST response is new — it was previously only on show.)',
      '',
      'status is an INT enum: 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled, 6=credited,',
      '7=partially_credited.',
      '',
      'Cancel Order on Invoice: cancels ONE child order without affecting sibling orders or their',
      'portion of the invoice; body {reason?}. 404 if the order does not belong to the invoice or',
      'the invoice does not belong to the caller.',
      '',
      'PDF: 200 + streamed file once rendering finishes (queued on issue), otherwise',
      '202 {status: "pending"} — poll again shortly rather than treating pending as an error.'
    ].join('\n')),
    folder('Returns (RMA)', [
      item('Check Return Eligibility', req('GET', 'orders/:order/return-eligibility', { v: { order: '1' } })),
      item('Preview Return', req('POST', 'orders/:order/returns/preview', { v: { order: '1' }, body: { lines: [{ order_item_id: '1', quantity: '1' }] } })),
      item('Create Return', req('POST', 'orders/:order/returns', { v: { order: '1' }, body: { lines: [{ order_item_id: '1', quantity: '1' }], reason: 'Item did not fit', notes: 'Original packaging intact' } })),
      item('List My Returns', req('GET', 'returns', { query: [['search', '', true], ['status', '1', true], ['orderId', '', true], ['refundMethod', '2', true], ['per_page', '15', false]] })),
      item('Show Return', req('GET', 'returns/:return', { v: { return: '1' } })),
      item('Attach Return Shipment', req('POST', 'returns/:return/shipment', { v: { return: '1' }, body: { carrier: 'Aramex', tracking_number: 'ARX123456789', tracking_url: 'https://www.aramex.com/track/ARX123456789', shipped_at: '2026-08-14' } }))
    ], [
      'Authenticated (auth:user-api). The customer\'s RMA flow: whole-order eligibility verdict,',
      'refund preview, opening a return, and attaching reverse-logistics tracking. Every write is',
      'double-gated (own order via findOneForUser AND own return via findForUser): a cross-customer',
      'or cross-tenant id returns 404, never 403. tenant_id/user_id come from the JWT claim only.',
      '',
      'eligibility returns {eligible, delivered_at, window_days, expires_at, reasons[], lines[]} with',
      'stable machine reason codes per line (window_expired, product_not_returnable, ...) that the',
      'storefront phrases/translates. preview is side-effect-free (REQ-053-007): PreviewReturnRequest',
      '{lines (OPTIONAL — omit or send [] to ask about the whole order), lines.*.order_item_id,',
      'lines.*.quantity (nullable)}. store: StoreReturnRequest {lines (required, min 1),',
      'lines.*.order_item_id (distinct — duplicates 422), lines.*.quantity (required, min 1),',
      'reason (max 1000), notes (max 2000)}; an ineligible payload raises 422 carrying the per-line',
      'verdict. attachShipment (only while the return is approved, else 422):',
      'StoreReturnShipmentRequest {carrier, tracking_number, tracking_url?, shipped_at?} —',
      'received_at is deliberately absent so a customer cannot close their own return.',
      '',
      'ReturnStatus int enum: 1=pending, 2=approved, 3=rejected, 4=received, 5=restocked, 6=refunded,',
      '7=exchanged. refundMethod int enum: 1=original_payment, 2=store_credit, 3=exchange.',
      'Filters (ReturnRequestFilter): search, status, orderId, refundMethod, dateRange; userId/',
      'tenantId are force-applied. per_page is read.'
    ].join('\n')),
    folder('Shipments / Tracking', [
      item('List Order Shipments', req('GET', 'shipments/orders/:order', { query: [['search', '', true]], v: { order: '1' } })),
      item('Track Shipment', req('GET', 'shipments/:shipment/tracking', { v: { shipment: '1' } })),
      item('Carrier Tracking Lookup', req('GET', 'shipments/:id/track', { v: { id: '1' } }))
    ], [
      'Authenticated (auth:user-api). Shipment listing and tracking resolved through the user\'s own',
      'order — a wrong-user or wrong-tenant id resolves to 404, never 403. listForOrder returns every',
      'shipment (with tracking events) for one of the caller\'s own orders; tracking resolves a single',
      'shipment by id for the caller (Modules/Shipping). No query parameters, no writes.',
      '',
      'Carrier Tracking Lookup (GET shipments/{id}/track) is the Modules/ShippingProvider surface:',
      'a read-only carrier tracking snapshot for one shipment id, tenant-scoped from the resolved',
      'user context. Unknown shipment → 404.',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Storefront', [
      item('Storefront Home', req('GET', 'storefront/home', { query: [['locale', 'en', true], ['currency_id', '1', true]] })),
      item('Storefront Products', req('GET', 'storefront/products', { query: [['search', '', true], ['categoryId', '', true], ['brandId', '', true], ['vendorId', '', true], ['minPrice', '', true], ['maxPrice', '', true], ['inStock', '', true], ['sort', '', true], ['per_page', '12', false], ['locale', 'en', true], ['currency_id', '1', true]] })),
      item('Storefront Product by Slug', req('GET', 'storefront/products/:slug', { v: { slug: 'product-slug' }, query: [['locale', 'en', true], ['currency_id', '1', true]] })),
      item('Storefront Settings', req('GET', 'storefront/settings')),
      item('Storefront Purchase Availability', {
        ...req('GET', 'storefront/purchase-availability', { headers: [{ key: 'X-Tenant-ID', value: '{{tenantId}}' }] }),
        auth: { type: 'noauth' }
      })
    ], [
      'PUBLIC guest-accessible storefront BFF — no token needed. The tenant is resolved via',
      'StorefrontTenantResolver (auth claim when a token is present, else host subdomain or a',
      'validated X-Tenant-ID header); an unresolvable/invalid tenant returns 404, never 403.',
      'When the resolved tenant is in maintenance mode the whole group short-circuits 503 before',
      'the controller. products lists PUBLISHED products only (active + published + active priced',
      'variant), per_page clamped 1..48 (default 12), sort ∈ relevance|price_asc|price_desc|newest|popular.',
      '{slug} resolves by slug; unpublished, suspended-vendor, or wrong-tenant products return 404.',
      'Home returns data.banners.homepage_hero and data.banners.homepage_promo. Product detail',
      'returns data.banners.product_page_side. Public banners include localized copy and alt text,',
      'desktop and mobile artwork, link_url and link_target. Eligibility is evaluated on each read.',
      'Home also composes tenant-configured sections (banners, CMS blocks, rails). Settings',
      'returns the public-safe subset only (announcement bar, branding, social links, cookie',
      'consent) — never tenant_id or maintenance internals. locale via Accept-Language header or',
      '?locale (default en) and currency_id (default 1) shape translations/prices.',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Product / Related & Recommendations', [
      item('Related Products', req('GET', 'products/:id/related', { v: { id: '1' }, query: [['limit', '12', true], ['placement', '1', true]] })),
      item('Frequently Bought Together', req('GET', 'products/:id/frequently-bought-together', { v: { id: '1' }, query: [['limit', '12', true]] })),
      item('Track Product View', req('POST', 'products/:id/track-view', { v: { id: '1' } })),
      item('Personalized Recommendations', req('GET', 'recommendations/personalized', { query: [['limit', '12', true]] })),
      item('Trending Products', req('GET', 'recommendations/trending', { query: [['limit', '12', true]] })),
      item('Recently Viewed', req('GET', 'recommendations/recently-viewed', { query: [['limit', '12', true]] })),
      item('Track Recommendation Event', req('POST', 'recommendations/:productId/track', { v: { productId: '1' }, body: { event: 'impression', rail: 'related' } }))
    ], [
      'Browse rails are PUBLIC (guest; tenant via the X-Tenant-ID header or domain); only Personalized',
      'Recommendations requires auth:user-api. Every rail returns the { rail, rail_key, rail_label,',
      'products[] } envelope with live re-validated product cards (id, name, slug, price, image, score).',
      'related optionally narrows tenant-pinned rows by placement (int enum: 1=product_page,',
      '2=cart_page, 3=homepage, 4=checkout_page); every rail accepts limit.',
      'Telemetry beacons are queued writes and always answer 202 Accepted: track-view records a',
      'recently-viewed entry — guests are identified by the X-Session-Id header (no token and no',
      'session header means nothing is recorded); track records impression|click events for a rail,',
      'where rail accepts the int enum (1=related, 2=frequently_bought, 3=recently_viewed,',
      '4=personalized, 5=trending, 6=bestseller) or a snake_case key (frequently_bought|fbt|',
      'recently_viewed|personalized|trending|bestseller|related, default related).',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Product / Reviews', [
      item('List Product Reviews', req('GET', 'products/:product/reviews', { v: { product: '1' }, query: [['search', '', true], ['rating', '', true], ['isVerifiedPurchase', '', true], ['per_page', '15', false]] })),
      item('Review Summary', req('GET', 'products/:product/reviews/summary', { v: { product: '1' } })),
      item('Create Review', req('POST', 'products/:product/reviews', { v: { product: '1' }, body: { order_item_id: '101', rating: '5', title: 'Excellent quality', body: 'Arrived fast and matches the description perfectly.' } })),
      item('Update Review', req('PUT', 'products/:product/reviews/:review', { v: { product: '1', review: '1' }, body: { rating: '4', title: 'Excellent quality', body: 'Updated after a week of use — still very happy.' } })),
      item('Delete Review', req('DELETE', 'products/:product/reviews/:review', { v: { product: '1', review: '1' } })),
      item('Upload Review Image', req('POST', 'products/:product/reviews/:review/images', { v: { product: '1', review: '1' }, formdata: [{ key: 'image', type: 'file', src: [] }] })),
      item('Vote Review Helpful', req('POST', 'products/:product/reviews/:review/vote', { v: { product: '1', review: '1' }, body: { vote: 'helpful' } }))
    ], [
      'Public reads — no token: approved reviews only, the cached rating summary (lazily computed on',
      'first read), and published questions. {product} binds the Product by numeric ID; the product\'s',
      'own tenant scopes the reads. Writes require auth:user-api and act only on the caller\'s OWN',
      'review in that product\'s tenant — another customer\'s review id returns 404, never 403.',
      'Create (StoreReviewRequest): order_item_id (required int — must be a delivered order line',
      'owned by the caller), rating (required int 1..5), title (nullable, max 200), body (nullable,',
      'max 5000). tenant_id/user_id/product_id come from route/context, NEVER the body. New reviews',
      'start pending unless the tenant\'s review_auto_approve setting is on (pre-moderation default).',
      'Update (edit window): rating/title/body only. Vote: {vote: helpful|not_helpful} — int enum',
      'internally (1=helpful, 2=not_helpful). Upload Review Image is multipart: an `image` file',
      'field (required, image, max 5120 KB).',
      'Review status enum: 1=pending, 2=approved, 3=rejected, 4=hidden. List filters (ReviewFilter):',
      'search (title/body/author), rating (1..5), isVerifiedPurchase (0|1), per_page (default 15).',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Product / Questions', [
      item('List Product Questions', req('GET', 'products/:product/questions', { v: { product: '1' }, query: [['search', '', true], ['per_page', '15', false]] })),
      item('Ask Product Question', req('POST', 'products/:product/questions', { v: { product: '1' }, body: { question: 'Does this ship with a EU plug adapter?' } }))
    ], [
      'Product Q&A lives in the Review module. List is PUBLIC — published questions only',
      '(ProductQuestionStatus enum: 1=pending, 2=published, 3=hidden), newest first, per_page default',
      '15; {product} binds the Product by numeric ID and its own tenant scopes the read.',
      'Ask requires auth:user-api. StoreQuestionRequest: question (required string, 5..1000 chars).',
      'product_id/tenant_id/user_id come from the URL binding and auth context, NEVER the body; the',
      'question is created pending until a vendor/tenant answers and publishes it (201 returns {id}).',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Search', [
      item('Search Products', req('GET', 'search/products', { query: [['q', 'wireless', false], ['categoryId', '', true], ['brandId', '', true], ['minPrice', '', true], ['maxPrice', '', true], ['inStock', '', true], ['per_page', '12', false]] }))
    ], [
      'PUBLIC storefront keyword search — no token (guests allowed). Tenant resolved from the',
      'authenticated claim when a token is present, else the X-Tenant-ID header / request domain;',
      'an unresolvable tenant returns 404, never 403. SearchProductsRequest: q (required string,',
      'max 255), categoryId (int), brandId (int), minPrice/maxPrice (numeric >= 0), inStock (bool',
      '0|1), per_page (int 1..100, default 12). Results are the tenant\'s published products only.',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('CMS (storefront)', [
      item('CMS Pages', req('GET', 'cms/pages')),
      item('CMS Page by Slug', req('GET', 'cms/pages/:slug', { v: { slug: 'about-us' } })),
      item('Navigation Menu by Location', req('GET', 'cms/navigation-menus/:location', { v: { location: 'header' } })),
      item('Content Blocks', req('GET', 'cms/content-blocks')),
      item('Content Block by Key', req('GET', 'cms/content-blocks/:key', { v: { key: 'homepage_hero' } }))
    ], [
      'PUBLIC by design (REQ-043-004) — policy/informational pages target pre-signup visitors, so no',
      'auth middleware runs; the tenant is resolved from the auth claim when a token is present, else',
      'the host subdomain or a validated X-Tenant-ID header. Only PUBLISHED pages and ACTIVE',
      'blocks/menus of the resolved tenant are exposed — drafts, archived pages, another tenant\'s',
      'content, or an unresolvable tenant all return 404, never 403 (anti-enumeration).',
      'pages/{slug} matches the canonical or per-locale translated slug ([A-Za-z0-9-_]+).',
      'navigation-menus/{location} ([a-z0-9_]+, e.g. header|footer) returns the active menu with',
      'ordered items and resolved link targets. content-blocks returns every active block so a',
      'storefront hydrates its chrome in one request; content-blocks/{key} ([a-z0-9_]+) returns one',
      'block rendered in the request locale.',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Loyalty (buyer)', [
      item('My Loyalty Account', req('GET', 'loyalty/account')),
      item('Loyalty Transactions', req('GET', 'loyalty/transactions', { query: [['type', '1', true], ['from', '', true], ['to', '', true], ['per_page', '15', false]] })),
      item('Expiring Points', req('GET', 'loyalty/expiring-points'))
    ], [
      'Authenticated (auth:user-api). The X-Tenant-Id header is REQUIRED on every request — a',
      'missing/invalid header aborts 422 tenant_context_required. account lazily creates and returns',
      'the caller\'s account: public_id, status key + int id (LoyaltyAccountStatus: 1=active,',
      '2=suspended, 3=closed), points/reserved/available balances, lifetime + qualifying points,',
      'current tier. transactions pages the account ledger (newest effective_at first) with filters',
      'type (int LoyaltyTransactionType: 1=purchase_earn, 2=first_order_bonus, 3=referral_bonus,',
      '4=birthday_bonus, 5=review_bonus, 6=campaign_bonus, 7=manual_credit, 8=manual_debit,',
      '9=redemption_debit, 10=redemption_restore, 11=earn_reversal, 12=expiry_debit,',
      '13=tier_adjustment, 14=migration_credit, 15=migration_debit), from/to (effective_at bounds,',
      'YYYY-MM-DD), per_page (default 15). expiring-points sums unreserved points expiring within',
      'the configured reminder windows (default 7/30/60 days). Reads are scoped to (tenant, caller).',
      'Tenant-scoped data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Wallet (buyer)', [
      item('My Wallet Accounts', req('GET', 'wallet/accounts', { query: [['currency_id', '', true], ['status', '1', true], ['page', '1', true], ['per_page', '15', false]] })),
      item('Wallet Account by Public Id', req('GET', 'wallet/accounts/:publicId', { v: { publicId: '{{walletPublicId}}' } })),
      item('Wallet Ledger', req('GET', 'wallet/accounts/:publicId/ledger', { v: { publicId: '{{walletPublicId}}' }, query: [['entry_type', '6', true], ['date_from', '', true], ['date_to', '', true], ['page', '1', true], ['per_page', '15', false]] }))
    ], [
      'Authenticated (auth:user-api). Tenant identity comes from the resolved context only',
      '(X-Tenant-ID header), never from the body — a missing tenant context fails the request.',
      'accounts lists the caller\'s OWN wallets for the tenant (one per currency) with filters',
      'currency_id, status (int WalletAccountStatus: 1=active, 2=frozen, 3=closing, 4=closed),',
      'page, per_page. {publicId} is the wallet\'s UUID public id (route constrained whereUuid):',
      'show returns the account plus its 5 most recent ledger entries; ledger pages the full',
      'semantic ledger with entry_type (int WalletLedgerEntryType: 1=refund_credit,',
      '2=refund_restoration_credit, 3=goodwill_credit, 4=manual_credit, 5=manual_debit,',
      '6=checkout_debit, 7=reversal_credit, 8=reversal_debit, 9=correction_credit,',
      '10=correction_debit, 11=migration_credit, 12=migration_debit, 13=recovery_offset_debit)',
      'and date_from/date_to (created_at bounds). Balances are DECIMAL(10,2) strings',
      '(posted/held/available). Wrong-tenant or wrong-owner reads return 404, never 403.'
    ].join('\n')),
    folder('Vendors (storefront)', [
      item('List Vendors', req('GET', 'vendors', { query: [['search', '', true], ['per_page', '15', false]] })),
      item('Vendor by Id', req('GET', 'vendors/:id', { v: { id: '1' } })),
      item('Vendor by Slug', req('GET', 'vendors/slug/:slug', { v: { slug: 'vendor-slug' } })),
      item('List Vendor Addresses', req('GET', 'vendor-addresses', { query: [['vendor_id', '1', false], ['type', '2', true], ['search', '', true], ['per_page', '15', false]] })),
      item('Vendor Address by Id', req('GET', 'vendor-addresses/:id', { v: { id: '1' } }))
    ], [
      'Authenticated (auth:user-api) — enforced in the controller constructors even though the route',
      'file carries no middleware. Customers see only vendors that are globally active AND approved',
      'for the resolved tenant (tenant_vendors.status = approved); a vendor approved on another',
      'tenant resolves as not-found. list supports search (name translation, email, phone, website)',
      'and per_page; :id resolves by numeric id, slug/:slug by slug. Vendor addresses are a vendor\'s',
      'public locations: index REQUIRES the vendor_id query param (422 when missing) and optionally',
      'filters type (int VendorAddressType: 1=legal, 2=warehouse, 3=office, 4=returns) and search;',
      'visible addresses are tenant-agnostic or explicitly scoped to the resolved tenant.',
      'Tenant-scoped storefront data; cross-tenant access returns 404, never 403.'
    ].join('\n')),
    folder('Gift Cards', [
      item('Validate Gift Card', req('POST', 'gift-cards/validate', { body: { code: '{{giftCardCode}}', currency_code: 'EGP' } })),
      item('Claim Gift Card', req('POST', 'gift-cards/claim', { body: { code: '{{giftCardCode}}' } })),
      item('My Gift Cards', req('GET', 'gift-cards')),
      item('Gift Card Detail', req('GET', 'gift-cards/:publicId', { v: { publicId: '{{giftCardPublicId}}' } }))
    ], 'Bearer codes are accepted only in POST bodies. Responses are masked and tenant scoped.'),
    folder('Storefront / Catalog (public)', [
      item('List Tenant Branches', req('GET', 'tenant-branches', { query: [['search', '', true]] })),
      item('Get Branch', req('GET', 'tenant-branches/:id', { v: { id: '1' } })),
      item('List Countries', req('GET', 'area/countries', { query: [['search', '', true], ['currencyId', '', true], ['per_page', '15', true]] })),
      item('Get Country', req('GET', 'area/countries/:id', { v: { id: '1' } })),
      item('List States', req('GET', 'area/states', { query: [['search', '', true], ['country_id', '', true], ['per_page', '15', true]] })),
      item('States by Country', req('GET', 'area/states/country/:country_id', { v: { country_id: '1' } })),
      item('Get State', req('GET', 'area/states/:id', { v: { id: '1' } })),
      item('List Cities', req('GET', 'area/cities', { query: [['search', '', true], ['country_id', '', true], ['state_id', '', true], ['per_page', '15', true]] })),
      item('Cities by Country', req('GET', 'area/cities/country/:country_id', { v: { country_id: '1' } })),
      item('Cities by State', req('GET', 'area/cities/state/:state_id', { v: { state_id: '1' } })),
      item('Get City', req('GET', 'area/cities/:id', { v: { id: '1' } })),
      item('List Currencies', req('GET', 'currencies', { query: [['search', '', true]] })),
      item('Get Currency', req('GET', 'currencies/:id', { v: { id: '1' } })),
      item('App Configs', req('GET', 'configs')),
      item('Web Configs', req('GET', 'configs/web')),
      item('Mobile Configs', req('GET', 'configs/mobile')),
      item('Terms', req('GET', 'configs/terms')),
      item('List Tags', req('GET', 'tags', { query: [['search', '', true]] })),
      item('List Colors', req('GET', 'colors', { query: [['search', '', true]] }))
    ], [
      'Public read endpoints (no token). Useful for storefront discovery, geolocation lookups,',
      'and shared config. Countries include nested currency when loaded (optional; may be null)',
      'and accept ?currencyId to narrow the list.',
      '',
      'Core reads (configs / tags / colors) are platform-wide reference data — NOT tenant-scoped —',
      'so they return the same set on every surface. Configs: index returns general + contacts +',
      'client_mobile; /web returns general + contacts; /mobile adds client_mobile; /terms returns the',
      'localized privacy_policy / terms_of_services / cancellation_policy trio for the current locale.',
      'Colors expose a translatable title per locale plus a code swatch.',
      '',
      'Tenant branches: `address.address` resolves for the request locale;',
      '`address.translations` is the locale-keyed map; nested `city` / `state` /',
      '`country` are included when eager-loaded. The former `address.label` field',
      'was removed. Branch `translations` is also a locale-keyed map, not a list.',
      '',
      'NOTE: presigned uploads are NOT public — see Support (auth:user-api required).'
    ].join('\n'))
  ]
};

const out = JSON.stringify(collection, null, 2);
fs.writeFileSync(path.join(__dirname, 'User APIs.postman_collection.json'), out + '\n');
console.log('User collection written:', collection.item.reduce((n, f) => n + f.item.length, 0), 'requests');
