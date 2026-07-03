<?php

declare(strict_types=1);

namespace Modules\Product\App\Imports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;

/**
 * Reads the imported spreadsheet and upserts products per row.
 * Duplicate-SKU rows REPLACE the existing product record (spec edge case).
 */
class ProductImportSheet implements ToCollection, WithChunkReading, WithHeadingRow
{
    public function __construct(
        protected int $tenantId,
        protected bool $override = true,
    ) {}

    public function chunkSize(): int
    {
        return 500;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $sku = $row->get('sku');

            try {
                DB::transaction(function () use ($row, $sku) {
                    $existing = $sku
                        ? Product::where('tenant_id', $this->tenantId)->where('sku', $sku)->first()
                        : null;

                    $payload = [
                        'tenant_id' => $this->tenantId,
                        'sku' => $sku,
                        'type' => $this->enumValue(ProductType::class, $row->get('type'), ProductType::SIMPLE),
                        'status' => $this->enumValue(ProductStatus::class, $row->get('status'), ProductStatus::DRAFT),
                        'is_featured' => (int) ($row->get('is_featured') ?? 0),
                        'published_at' => $existing?->published_at,
                    ];

                    if ($existing && $this->override) {
                        $existing->update($payload);

                        return;
                    }

                    if (! $existing) {
                        Product::create($payload);
                    }
                });
            } catch (\Throwable $e) {
                // Swallow per-row errors so a single bad row doesn't abort the batch.
                report($e);
            }
        }
    }

    /**
     * Coerce an imported enum value (int/string label) to the backing value.
     */
    protected function enumValue(string $enumClass, mixed $value, $default): int
    {
        if ($value === null || $value === '') {
            return $default->value;
        }

        if (is_numeric($value)) {
            $case = $enumClass::tryFrom((int) $value);

            return $case?->value ?? $default->value;
        }

        foreach ($enumClass::cases() as $case) {
            if (strcasecmp($case->name, (string) $value) === 0) {
                return $case->value;
            }
        }

        return $default->value;
    }
}
