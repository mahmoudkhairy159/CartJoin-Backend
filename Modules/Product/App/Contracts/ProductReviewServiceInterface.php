<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Closure;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Models\Product;

interface ProductReviewServiceInterface
{
    public function state(int $productId): array;

    public function events(int $productId, ?int $beforeId = null): array;

    public function submit(int $productId, array $command): array;

    public function approve(int $productId, array $command): array;

    public function reject(int $productId, array $command): array;

    public function unpublish(int $productId): array;

    /** Lock and audit material edits; ordinary stock/pricing changes do not invalidate review. */
    public function edit(int $productId, Closure $write, Closure|bool $material = true): mixed;

    public function authorizeVisibility(Product $candidate): void;

    public function archiveOrDelete(int $productId, Closure $delete): bool;

    /** Trusted queued import identity; authorization is rechecked against current roles. */
    public function withImportContext(ProductReviewContext $context, Closure $work): mixed;
}
