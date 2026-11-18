<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductReviewEvent;

interface ProductReviewRepositoryInterface
{
    public function product(ProductReviewContext $context, int $id, bool $lock = false): Product;

    public function actor(ProductReviewContext $context): Model;

    public function lockOwner(int $tenantId): void;

    public function snapshot(Product $product): array;

    public function eventByRequest(Product $product, string $key): ?ProductReviewEvent;

    public function latest(Product $product, ?array $actions = null, ?int $vendorId = null): ?ProductReviewEvent;

    public function events(Product $product, ?int $beforeId = null, int $limit = 100, ?int $vendorId = null): Collection;

    public function append(array $data): ProductReviewEvent;

    public function save(Product $product, array $data): Product;

    public function hasHistory(Product $product): bool;
}
