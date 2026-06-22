# 09 — API Structure & Code Organization

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## API Surface Layers

Every module exposes endpoints on one or more of these surfaces:

| Surface | Route File | Auth Guard | Base Prefix |
|---|---|---|---|
| Platform Admin API | `admin-api.php` | `auth:admin-api` | `/api/admin/` |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` | `/api/tenant/` |
| **Vendor Admin API** | **`vendor-api.php`** | **`auth:vendor-api`** | **`/api/vendor/`** |
| User API | `user-api.php` | `auth:user-api` | `/api/user/` |

All four guards are JWT guards defined in `config/auth.php`. There is **no
separate public surface**: unauthenticated storefront routes (catalog browse,
FAQs, contact-message submission) live in `user-api.php` without the
`auth:user-api` middleware. Earlier planning referenced a `public-api.php`
file; treat that as folded into the user surface.

### Vendor API Middleware Stack
```
api → auth:vendor-api → ResolveVendorTenantMiddleware → VendorPermissionMiddleware:key
```

`ResolveVendorTenantMiddleware` validates on every request:
1. `vendor_admins.status = active`
2. `tenant_vendors WHERE vendor_id = auth.vendor_id AND tenant_id = X-Tenant-ID AND status = approved`
3. Calls `tenancy()->initialize($tenant)` and activates `BelongsToTenant` trait

---

## Route Organization per Module

### Product Module Example

**`admin-api.php`** — platform admin moderate products
```
GET    /api/admin/products
GET    /api/admin/products/{product}
PUT    /api/admin/products/{product}        (moderate/deactivate)
DELETE /api/admin/products/{product}
GET    /api/admin/products/export
```

**`tenant-api.php`** — tenant admin manage their catalog
```
GET    /api/tenant/categories
POST   /api/tenant/categories
PUT    /api/tenant/categories/{category}
DELETE /api/tenant/categories/{category}

GET    /api/tenant/brands
POST   /api/tenant/brands
...

GET    /api/tenant/products
POST   /api/tenant/products
GET    /api/tenant/products/{product}
PUT    /api/tenant/products/{product}
DELETE /api/tenant/products/{product}
POST   /api/tenant/products/{product}/publish
POST   /api/tenant/products/{product}/unpublish
POST   /api/tenant/products/{product}/variants
PUT    /api/tenant/products/{product}/variants/{variant}
DELETE /api/tenant/products/{product}/variants/{variant}
POST   /api/tenant/products/import
GET    /api/tenant/products/export
```

**`user-api.php`** — User interactions (`auth:user-api`)
```
GET    /api/user/wishlists
POST   /api/user/wishlists/items
DELETE /api/user/wishlists/items/{variant}

GET    /api/user/cart
POST   /api/user/cart/items
PUT    /api/user/cart/items/{item}
DELETE /api/user/cart/items/{item}
POST   /api/user/cart/coupon
DELETE /api/user/cart/coupon
POST   /api/user/cart/shipping-estimate

POST   /api/user/checkout
GET    /api/user/orders
GET    /api/user/orders/{order}
POST   /api/user/orders/{order}/cancel

POST   /api/user/orders/{order}/pay
GET    /api/user/payment/methods
```

**`user-api.php`** — unauthenticated storefront (same file, **no** `auth:user-api` middleware)
```
GET    /api/user/categories
GET    /api/user/categories/{slug}
GET    /api/user/brands
GET    /api/user/products
GET    /api/user/products/{slug}
GET    /api/user/search
GET    /api/user/flash-sales/active
GET    /api/user/banners/{placement}
GET    /api/user/faqs
GET    /api/user/faqs/{id}
POST   /api/user/contact-messages
```

---

## Controller Structure

Controllers are thin — they validate (via FormRequests), call one service
method, and return a resource response.

```php
class ProductController extends Controller
{
    public function __construct(
        private readonly ProductServiceInterface $productService
    ) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        $products = $this->productService->list($request->validated());
        return $this->successResponse(ProductCollection::make($products));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->create($request->validated());
        return $this->successResponse(ProductResource::make($product), 201);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->productService->update($product, $request->validated());
        return $this->successResponse(ProductResource::make($product));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->productService->delete($product);
        return $this->successResponse(null, 200, __('product::app.products.deleted'));
    }
}
```

---

## Service Layer

Services contain business logic. They call repositories for data access.
They do NOT directly use Eloquent query builder. They may call other services.

```php
interface ProductServiceInterface
{
    public function list(array $filters): LengthAwarePaginator;
    public function create(array $data): Product;
    public function update(Product $product, array $data): Product;
    public function delete(Product $product): bool;
    public function publish(Product $product): Product;
    public function unpublish(Product $product): Product;
}

class ProductService implements ProductServiceInterface
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly ProductMediaService $mediaService,
        private readonly InventoryService $inventoryService,
    ) {}

    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $product = $this->productRepository->create($data);
            if ($data['type'] === 'simple') {
                $this->inventoryService->initBalance($product->defaultVariant);
            }
            return $product;
        });
    }
}
```

---

## Repository Layer

Repositories handle all Eloquent/DB interactions. They return Eloquent models
or collections. No business logic lives here.

```php
class ProductRepository
{
    public function __construct(private readonly Product $model) {}

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->model
            ->filter($filters)           // EloquentFilter
            ->with(['translations', 'brand', 'categories'])
            ->paginate($filters['per_page'] ?? 15);
    }

    public function create(array $data): Product
    {
        $product = $this->model->create($data);
        $product->translations()->createMany($data['translations'] ?? []);
        $product->categories()->sync($data['category_ids'] ?? []);
        return $product->load('translations', 'categories');
    }
}
```

---

## FormRequest Structure

All FormRequests override `failedValidation()` to throw `HttpResponseException`
(following the project pattern observed in existing requests).

```php
class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('catalog.products.create');
    }

    public function rules(): array
    {
        return [
            'translations'                => 'required|array|min:1',
            'translations.*.locale'       => 'required|string|in:en,ar',
            'translations.*.name'         => 'required|string|max:255',
            'translations.*.slug'         => 'nullable|string|max:255',
            'type'                        => 'required|in:simple,variable',
            'brand_id'                    => 'nullable|exists:brands,id',
            'category_ids'                => 'required|array|min:1',
            'category_ids.*'              => 'exists:categories,id',
            'status'                      => 'required|in:draft,active,inactive',
            'sku'                         => ['nullable', 'string',
                                              Rule::unique('products')->where(
                                                  fn ($q) => $q->where('tenant_id', tenant('id'))
                                              )],
            'price'                       => 'required_if:type,simple|numeric|min:0',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            $this->errorResponse($validator->errors(), 422)
        );
    }
}
```

---

## Resource Structure

Resources shape API output. Use `JsonResource` for single records,
`ResourceCollection` for paginated lists.

```php
class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,          // translated
            'slug'            => $this->slug,
            'type'            => $this->type,
            'status'          => $this->status,
            'price'           => $this->when($this->type === 'simple', $this->price),
            'compare_at_price'=> $this->when($this->type === 'simple', $this->compare_at_price),
            'image_url'       => $this->image_url,
            'is_featured'     => $this->is_featured,
            'brand'           => BrandResource::make($this->whenLoaded('brand')),
            'categories'      => CategoryResource::collection($this->whenLoaded('categories')),
            'variants'        => ProductVariantResource::collection($this->whenLoaded('variants')),
            'images'          => ProductImageResource::collection($this->whenLoaded('images')),
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
        ];
    }
}
```

---

## DTO Pattern (for complex operations)

For complex service method inputs, use simple readonly PHP classes (DTOs):

```php
readonly class CreateOrderDTO
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $cartId,
        public int $shippingMethodId,
        public array $billingAddress,
        public array $shippingAddress,
        public string $paymentProvider,
        public ?string $couponCode = null,
    ) {}
}
```

Use DTOs when a service method takes more than 3-4 parameters, or when
the input structure is complex enough to warrant documentation via type hints.
Not every service method needs a DTO — simple CRUD services use plain arrays.

---

## Response Shape

Following existing `ApiResponseTrait`:

```json
// Success
{
  "success": true,
  "statusCode": 200,
  "data": { ... },
  "message": "optional message"
}

// Paginated list
{
  "success": true,
  "statusCode": 200,
  "data": {
    "items": [...],
    "pagination": {
      "total": 100,
      "per_page": 15,
      "current_page": 1,
      "last_page": 7
    }
  }
}

// Error
{
  "success": false,
  "statusCode": 422,
  "message": "Validation failed",
  "errors": {
    "email": ["The email field is required."]
  }
}
```

---

## Policy Structure

Policies gate resource-level authorization for user-facing operations.

```php
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id
            && $order->tenant_id === tenant('id');
    }

    public function cancel(User $user, Order $order): bool
    {
        return $this->view($user, $order)
            && in_array($order->status, ['pending', 'confirmed']);
    }
}
```

Register policies in `AuthServiceProvider`.
For tenant admin authorization, use the permission middleware
(`permission:orders.cancel`) rather than policies.

---

## Error Handling

| Scenario | HTTP Status | Behavior |
|---|---|---|
| Validation failure | 422 | FormRequest failedValidation() |
| Not found (tenant-scoped) | 404 | ModelNotFoundException handler |
| Unauthorized (wrong tenant) | 404 | Return 404, not 403, to avoid leaking existence |
| Forbidden (no permission) | 403 | PermissionDeniedException handler |
| Unauthenticated | 401 | Sanctum/JWT unauthenticated handler |
| Business rule violation | 422 | Throw custom exception (e.g., OutOfStockException) |
| Payment provider error | 502 | PaymentGatewayException → 502 with safe message |
| Rate limit exceeded | 429 | ThrottleRequestsException handler |
| Server error | 500 | Generic error, details logged but not exposed |

All exceptions should be registered in `bootstrap/app.php` exception rendering.
Log all 5xx errors to the log channel. Never expose stack traces in production.

---

## Validation Best Practices

1. Validate tenant-scoped uniqueness in FormRequest rules using `Rule::unique()`
   with a `where` clause adding `tenant_id`.
2. Validate that referenced IDs belong to the current tenant:
   ```php
   Rule::exists('categories', 'id')->where('tenant_id', tenant('id'))
   ```
3. Never trust `tenant_id` from request body. Always derive from middleware
   context (`tenant('id')` from the `stancl/tenancy` package).
4. Validate enum values using `in:` rule or Laravel `Enum` rule.
5. For nested arrays (variants, translations), use `array` + `*` dot notation.
