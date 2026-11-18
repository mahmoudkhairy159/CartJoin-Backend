<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Modules\Core\App\Models\ImportJob;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Models\Product;

interface ProductImportRepositoryInterface
{
    public function open(ProductReviewContext $context, string $path): ImportJob;

    public function job(int $id, int $tenantId): ImportJob;

    public function status(ImportJob $job, string $status): void;

    public function claim(ImportJob $job): bool;

    public function failed(int $id, int $tenantId): void;

    public function failForFeature(ImportJob $job): void;

    public function row(ImportJob $job, int $number, array $errors): void;

    public function result(ImportJob $job): array;

    public function product(int $tenantId, ?string $sku): ?Product;

    public function write(?Product $product, array $data): Product;
}
