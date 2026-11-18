<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\ProductReviewRepositoryInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductReviewEvent;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class ProductReviewRepository extends CustomBaseRepository implements ProductReviewRepositoryInterface
{
    public function model(): string
    {
        return ProductReviewEvent::class;
    }

    public function product(ProductReviewContext $context, int $id, bool $lock = false): Product
    {
        return app(ProductRepository::class)->reviewQuery()->whereKey($id)
            ->when($context->tenantId !== null, fn ($q) => $q->where('tenant_id', $context->tenantId))
            ->when($context->type === ProductReviewActorType::VENDOR, fn ($q) => $q->where('vendor_id', $context->vendorId))
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function actor(ProductReviewContext $context): Model
    {
        $actor = match ($context->type) {
            ProductReviewActorType::PLATFORM => Admin::query()->with('role')->find($context->actorId),
            ProductReviewActorType::TENANT => TenantAdmin::query()->where('tenant_id', $context->tenantId)
                ->with(['role' => fn ($q) => $q->where('tenant_id', $context->tenantId)])->find($context->actorId),
            ProductReviewActorType::VENDOR => VendorAdmin::query()->where('vendor_id', $context->vendorId)
                ->with(['role' => fn ($q) => $q->where('vendor_id', $context->vendorId)])->find($context->actorId),
            default => null,
        };
        if (! $actor || ! (int) $actor->is_active || (int) $actor->blocked !== 0 || $actor->getAttribute('deleted_by_user_at') !== null) {
            throw new AuthorizationException;
        }
        if ($context->type === ProductReviewActorType::VENDOR && ! DB::table('tenant_vendors as link')->join('vendors as vendor', 'vendor.id', '=', 'link.vendor_id')
            ->where('link.tenant_id', $context->tenantId)->where('link.vendor_id', $context->vendorId)->where('link.status', 2)->where('vendor.is_active', 1)->exists()) {
            throw new AuthorizationException;
        }

        return $actor;
    }

    public function lockOwner(int $tenantId): void
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    public function snapshot(Product $product): array
    {
        $tenantId = (int) $product->tenant_id;
        $id = (int) $product->id;
        $core = Arr::only($product->getAttributes(), ['vendor_id', 'brand_id', 'type', 'sku', 'slug', 'weight', 'weight_unit', 'width', 'height', 'depth', 'dimension_unit', 'is_returnable', 'tax_class_id']);
        $core['image_fingerprint'] = $product->getRawOriginal('image') ? hash('sha256', (string) $product->getRawOriginal('image')) : null;
        $core['translations'] = DB::table('product_translations')->where('product_id', $id)->orderBy('locale')->get()->map(fn ($row) => Arr::only((array) $row, ['locale', 'name', 'slug', 'description', 'short_description', 'meta_title', 'meta_description']))->all();
        $core['categories'] = DB::table('product_category')->where('product_id', $id)->orderBy('category_id')->get(['category_id', 'is_primary'])
            ->map(fn ($row) => ['category_id' => (int) $row->category_id, 'is_primary' => (int) $row->is_primary])->all();
        $core['images'] = DB::table('product_images')->where('product_id', $id)
            ->whereExists(fn ($owner) => $owner->selectRaw('1')->from('products')->whereColumn('products.id', 'product_images.product_id')->where('products.tenant_id', $tenantId))
            ->orderBy('id')->get()
            ->map(fn ($row) => [...Arr::only((array) $row, ['id', 'variant_id', 'alt_text', 'sort_order', 'is_primary']), 'file_fingerprint' => hash('sha256', (string) $row->path)])->all();
        $variants = DB::table('product_variants')->where('tenant_id', $tenantId)->where('product_id', $id)->orderBy('id')->get();
        $ids = $variants->pluck('id')->all();
        $translations = DB::table('product_variant_translations')->whereIn('variant_id', $ids)->orderBy('locale')->get()->groupBy('variant_id');
        $attributes = DB::table('product_variant_attributes')->whereIn('variant_id', $ids)->orderBy('attribute_value_id')->get()->groupBy('variant_id');
        $core['variants'] = $variants->map(fn ($variant) => [...Arr::only((array) $variant, ['id', 'sku', 'weight', 'is_active', 'image_id']),
            'translations' => ($translations->get($variant->id) ?? collect())->map(fn ($row) => Arr::only((array) $row, ['locale', 'name', 'description']))->all(),
            'attribute_value_ids' => ($attributes->get($variant->id) ?? collect())->pluck('attribute_value_id')->map(fn ($value) => (int) $value)->all(),
        ])->all();

        return $core;
    }

    public function eventByRequest(Product $product, string $key): ?ProductReviewEvent
    {
        return $this->withActors($this->ownedEvents($product))->where('idempotency_key', $key)->first();
    }

    public function latest(Product $product, ?array $actions = null, ?int $vendorId = null): ?ProductReviewEvent
    {
        return $this->withActors($this->ownedEvents($product))->when($vendorId !== null, fn ($q) => $q->where('product_review_events.vendor_id', $vendorId))
            ->when($actions !== null, fn ($q) => $q->whereIn('action', $actions))->orderByDesc('id')->first();
    }

    public function events(Product $product, ?int $beforeId = null, int $limit = 100, ?int $vendorId = null): Collection
    {
        return $this->withActors($this->ownedEvents($product))->when($vendorId !== null, fn ($q) => $q->where('product_review_events.vendor_id', $vendorId))
            ->when($beforeId !== null, fn ($q) => $q->where('product_review_events.id', '<', $beforeId))
            ->orderByDesc('product_review_events.id')->limit(min(100, max(1, $limit)))->get();
    }

    public function append(array $data): ProductReviewEvent
    {
        return ProductReviewEvent::create($data);
    }

    public function save(Product $product, array $data): Product
    {
        $product->forceFill($data)->save();

        return $product->fresh();
    }

    public function hasHistory(Product $product): bool
    {
        return $this->ownedEvents($product)->exists();
    }

    private function ownedEvents(Product $product): Builder
    {
        return ProductReviewEvent::query()->where('product_review_events.tenant_id', $product->tenant_id)->where('product_review_events.product_id', $product->id);
    }

    private function withActors(Builder $query): Builder
    {
        return $query->leftJoin('admins as review_platform_actor', fn ($join) => $join->on('review_platform_actor.id', '=', 'product_review_events.actor_id')->where('product_review_events.actor_type', 1))
            ->leftJoin('tenant_admins as review_store_actor', fn ($join) => $join->on('review_store_actor.id', '=', 'product_review_events.actor_id')->on('review_store_actor.tenant_id', '=', 'product_review_events.tenant_id')->where('product_review_events.actor_type', 2))
            ->leftJoin('vendor_admins as review_vendor_actor', fn ($join) => $join->on('review_vendor_actor.id', '=', 'product_review_events.actor_id')->on('review_vendor_actor.vendor_id', '=', 'product_review_events.vendor_id')->where('product_review_events.actor_type', 3))
            ->select('product_review_events.*')->selectRaw('COALESCE(review_platform_actor.name, review_store_actor.name, review_vendor_actor.name) as actor_name');
    }
}
