<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use Modules\Cms\App\Enums\ContentBlockType;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Product\App\Models\Product;

final readonly class ContentBlockPresentation
{
    public function __construct(private CmsContent $content) {}

    public function snapshot(ContentBlock $block): array
    {
        return [
            'key' => $block->key,
            'type' => ($block->type ?? ContentBlockType::HTML)->value,
            'image_url' => $block->image_url,
            'link_url' => $block->link_url,
            'product_ids' => $block->product_ids,
            'translations' => $block->getTranslationsArray(),
        ];
    }

    public function publicPayload(ContentBlock $block, ?array $snapshot = null, ?array $products = null): array
    {
        $data = $snapshot ?? $this->publishedSnapshot($block);
        $type = ContentBlockType::from((int) $data['type']);
        $translations = $data['translations'] ?? [];
        $locale = app()->getLocale();
        $available = array_filter($translations[$locale] ?? [], static fn ($value) => $value !== null && $value !== '');
        $localized = array_replace($translations['en'] ?? [], $available);
        $title = $localized['title'] ?? null;
        $body = $localized['body'] ?? null;
        $raw = $localized['content'] ?? null;

        if ($raw !== null && $title === null && $body === null) {
            if ($type === ContentBlockType::TEXT) {
                $parts = explode("\n", $raw, 2);
                $title = count($parts) > 1 ? $parts[0] : null;
                $body = $parts[1] ?? $parts[0];
            } else {
                $body = $raw;
            }
        }

        $html = match ($type) {
            ContentBlockType::HTML => $this->content->html($body),
            ContentBlockType::MARKDOWN => $this->content->markdown($body),
            default => null,
        };

        return [
            'id' => $block->id,
            'tenant_id' => $block->tenant_id,
            'key' => $data['key'],
            'type' => $type->value,
            'type_label' => $type->label(),
            'format' => strtolower($type->name),
            'is_active' => $block->is_active,
            'content_locale' => $available !== [] ? $locale : (isset($translations['en']) ? 'en' : null),
            'title' => $title,
            'body' => $type === ContentBlockType::HTML ? $html : $body,
            'content' => $type === ContentBlockType::HTML
                ? ($raw === null || $raw === $body ? $html : $this->content->html($raw))
                : ($raw ?? $body),
            'rendered_html' => $html,
            'image_url' => $this->content->url($data['image_url'] ?? null),
            'image_alt' => $localized['image_alt'] ?? null,
            'link_url' => $type === ContentBlockType::IMAGE_CTA ? $this->content->url($data['link_url'] ?? null) : null,
            'cta_label' => $type === ContentBlockType::IMAGE_CTA ? ($localized['cta_label'] ?? null) : null,
            'products' => $type === ContentBlockType::PRODUCT_LIST
                ? $this->orderedProducts($data['product_ids'] ?? [], $products ?? $this->productsFor($block->tenant_id, $data['product_ids'] ?? []))
                : [],
            'created_at' => $block->created_at?->toISO8601String(),
            'updated_at' => $block->updated_at?->toISO8601String(),
        ];
    }

    public function publicPayloads(int $tenantId, array $records): array
    {
        $prepared = [];
        $productIds = [];
        foreach ($records as [$block, $snapshot]) {
            $snapshot ??= $this->publishedSnapshot($block);
            $prepared[] = [$block, $snapshot];
            if ((int) $snapshot['type'] === ContentBlockType::PRODUCT_LIST->value) {
                $productIds = array_merge($productIds, $snapshot['product_ids'] ?? []);
            }
        }
        $products = $this->productsFor($tenantId, array_unique($productIds));

        return array_map(fn (array $record) => $this->publicPayload($record[0], $record[1], $products), $prepared);
    }

    private function publishedSnapshot(ContentBlock $block): array
    {
        if ($block->published_revision_id === null) {
            return $this->snapshot($block);
        }
        $revision = $block->publishedRevision;
        if ($revision !== null && (int) $revision->content_block_id === $block->id
            && (int) $revision->tenant_id === (int) $block->tenant_id && $revision->published_at !== null) {
            return $revision->payload;
        }

        return ['key' => $block->key, 'type' => ContentBlockType::TEXT->value, 'translations' => []];
    }

    private function productsFor(int $tenantId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Product::query()->where('products.tenant_id', $tenantId)->published()->whereKey(array_values($ids))
            ->with('translations')->get()
            ->filter(fn (Product $product) => is_string($product->slug) && $product->slug !== '')
            ->mapWithKeys(fn (Product $product) => [$product->id => [
                'id' => $product->id,
                'title' => $product->name,
                'slug' => $product->slug,
                'image_url' => $this->content->url($product->image_url),
                'href' => '/product/'.rawurlencode($product->slug),
            ]])->all();
    }

    private function orderedProducts(array $ids, array $products): array
    {
        return array_values(array_filter(array_map(fn ($id) => $products[$id] ?? null, $ids)));
    }
}
