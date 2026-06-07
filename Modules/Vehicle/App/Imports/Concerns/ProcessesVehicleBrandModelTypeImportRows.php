<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Imports\Concerns;

use App\Support\ImportDryRunRollbackException;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\Importable;
use Modules\Vehicle\App\Models\VehicleBrand;
use Modules\Vehicle\App\Models\VehicleModel;
use Modules\Vehicle\App\Models\VehicleModelType;

trait ProcessesVehicleBrandModelTypeImportRows
{
    use Importable;

    private array $stats = [
        'total' => 0,
        'created' => 0,
        'updated' => 0,
        'failed' => 0,
        'skipped' => 0,
        'skipped_empty' => 0,
        'skipped_duplicated' => 0,
        'errors' => [],
    ];

    abstract protected function isDryRun(): bool;

    public function collection(Collection $rows): void
    {
        $this->stats['total'] += $rows->count();

        foreach ($rows as $index => $row) {
            try {
                $this->processRow($row, $index);
            } catch (Exception $e) {
                $this->logRowError($index, $e->getMessage(), $row->toArray());
            }
        }

        $this->logChunkStats($rows->count());
    }

    private function processRow(Collection $row, int $index): void
    {
        if ($this->isEmptyRow($row)) {
            $this->stats['skipped']++;
            $this->stats['skipped_empty']++;

            return;
        }

        $data = $this->normalizeRowData($row);

        if (! $this->validateRow($data, $index)) {
            return;
        }

        try {
            DB::transaction(function () use ($data) {
                $brand = null;
                $model = null;
                $createdInRow = 0;
                $updatedInRow = 0;
                $rowHadSuppressedUpdate = false;

                if (! empty($data['brand_translations'])) {
                    [$brand, $brandCreated, $brandUpdated] = $this->findOrCreateBrand(
                        $data['brand_translations'],
                        $data['status'],
                        $data['order'],
                        $data['brand_id'],
                        $rowHadSuppressedUpdate,
                    );
                    if ($brandCreated) {
                        $createdInRow++;
                    }
                    if ($brandUpdated) {
                        $updatedInRow++;
                    }
                } elseif (! empty($data['brand_id'])) {
                    $brand = VehicleBrand::find($data['brand_id']);
                }

                if (! empty($data['model_translations'])) {
                    $resolvedBrandId = $data['brand_id'] ?? $brand?->id;
                    if (! $resolvedBrandId) {
                        throw new Exception('brand_id is required when importing model translations.');
                    }

                    [$model, $modelCreated, $modelUpdated] = $this->findOrCreateModel(
                        $data['model_translations'],
                        (int) $resolvedBrandId,
                        $data['status'],
                        $data['order'],
                        $data['brand_model_id'],
                        $rowHadSuppressedUpdate,
                    );
                    if ($modelCreated) {
                        $createdInRow++;
                    }
                    if ($modelUpdated) {
                        $updatedInRow++;
                    }
                } elseif (! empty($data['brand_model_id'])) {
                    $model = VehicleModel::find($data['brand_model_id']);
                }

                if (! empty($data['model_type_translations'])) {
                    $resolvedModelId = $data['brand_model_id'] ?? $model?->id;
                    if (! $resolvedModelId) {
                        throw new Exception('brand_model_id is required when importing model type translations.');
                    }

                    $resolvedBrandId = $data['brand_id'] ?? $model?->vehicle_brand_id ?? $brand?->id;
                    if (! $resolvedBrandId) {
                        throw new Exception('brand_id is required (or inferable) when importing model type translations.');
                    }

                    [, $typeCreated, $typeUpdated] = $this->findOrCreateModelType(
                        $data['model_type_translations'],
                        (int) $resolvedModelId,
                        (int) $resolvedBrandId,
                        $data['status'],
                        $data['order'],
                        $rowHadSuppressedUpdate,
                    );
                    if ($typeCreated) {
                        $createdInRow++;
                    }
                    if ($typeUpdated) {
                        $updatedInRow++;
                    }
                }

                $this->stats['created'] += $createdInRow;
                $this->stats['updated'] += $updatedInRow;
                if ($rowHadSuppressedUpdate) {
                    $this->stats['skipped']++;
                    $this->stats['skipped_duplicated']++;
                }

                if ($this->isDryRun()) {
                    throw new ImportDryRunRollbackException;
                }
            });
        } catch (ImportDryRunRollbackException) {
            // Stats updated; DB rolled back.
        }
    }

    private function getRowValue(Collection $row, string $key, mixed $default = ''): mixed
    {
        $alt = str_replace('_', '-', $key);

        return $row->get($key) ?? $row->get($alt) ?? $default;
    }

    /** @return array<string, string> locale => title */
    private function readTranslationsFromRow(Collection $row, string $prefix): array
    {
        $locales = $this->getSupportedLocales();
        $out = [];
        foreach ($locales as $locale) {
            $value = $this->trim($this->getRowValue($row, $prefix.'_'.$locale));
            if ($value !== '') {
                $out[$locale] = $value;
            }
        }

        return $out;
    }

    private function isEmptyRow(Collection $row): bool
    {
        $brandEn = $this->trim($this->getRowValue($row, 'brand_title_en'));
        $brandAr = $this->trim($this->getRowValue($row, 'brand_title_ar'));
        $brandSingle = $this->trim($this->getRowValue($row, 'brand_title'));
        $modelEn = $this->trim($this->getRowValue($row, 'model_title_en'));
        $modelAr = $this->trim($this->getRowValue($row, 'model_title_ar'));
        $modelSingle = $this->trim($this->getRowValue($row, 'model_title'));
        $typeEn = $this->trim($this->getRowValue($row, 'model_type_en'));
        $typeAr = $this->trim($this->getRowValue($row, 'model_type_ar'));
        $typeSingle = $this->trim($this->getRowValue($row, 'model_type_title'));
        $hasBrand = $brandEn !== '' || $brandAr !== '' || $brandSingle !== '';
        $hasModel = $modelEn !== '' || $modelAr !== '' || $modelSingle !== '';
        $hasType = $typeEn !== '' || $typeAr !== '' || $typeSingle !== '';

        return ! $hasBrand && ! $hasModel && ! $hasType;
    }

    private function normalizeRowData(Collection $row): array
    {
        $brandTranslations = $this->readTranslationsFromRow($row, 'brand_title');
        if ($brandTranslations === []) {
            $single = $this->trim($this->getRowValue($row, 'brand_title'));
            if ($single !== '') {
                foreach ($this->getSupportedLocales() as $locale) {
                    $brandTranslations[$locale] = $single;
                }
            }
        }
        $modelTranslations = $this->readTranslationsFromRow($row, 'model_title');
        if ($modelTranslations === []) {
            $single = $this->trim($this->getRowValue($row, 'model_title'));
            if ($single !== '') {
                foreach ($this->getSupportedLocales() as $locale) {
                    $modelTranslations[$locale] = $single;
                }
            }
        }
        $modelTypeTranslations = $this->readTranslationsFromRow($row, 'model_type');
        if ($modelTypeTranslations === []) {
            $single = $this->trim((string) ($this->getRowValue($row, 'model_type_title') ?? $this->getRowValue($row, 'model_type')));
            if ($single !== '') {
                foreach ($this->getSupportedLocales() as $locale) {
                    $modelTypeTranslations[$locale] = $single;
                }
            }
        }

        return [
            'brand_translations' => $brandTranslations,
            'model_translations' => $modelTranslations,
            'model_type_translations' => $modelTypeTranslations,
            'brand_id' => $this->parseInt($this->getRowValue($row, 'brand_id')),
            'brand_model_id' => $this->parseInt($this->getRowValue($row, 'brand_model_id')),
            'status' => $this->parseStatus($this->getRowValue($row, 'status', '1')),
            'order' => $this->parseOrder($this->getRowValue($row, 'order', '0')),
        ];
    }

    private function trim(mixed $value): string
    {
        return trim((string) $value);
    }

    private function parseInt(mixed $value): ?int
    {
        $v = trim((string) $value);

        return $v === '' ? null : (is_numeric($v) ? (int) $v : null);
    }

    private function parseStatus(mixed $value): int
    {
        $v = strtolower(trim((string) $value));
        if (is_numeric($v)) {
            return (int) $v === 1 ? 1 : 0;
        }

        return in_array($v, ['1', 'active', 'true', 'yes'], true) ? 1 : 0;
    }

    private function parseOrder(mixed $value): int
    {
        $v = trim((string) $value);

        return is_numeric($v) ? max(0, (int) $v) : 0;
    }

    private function getSupportedLocales(): array
    {
        if (function_exists('core') && core()) {
            return core()->getSupportedLanguagesKeys();
        }

        return ['en'];
    }

    private function validateRow(array $data, int $index): bool
    {
        if (empty($data['brand_translations']) && empty($data['model_translations']) && empty($data['model_type_translations'])) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['general' => ['Brand, model or model type must have at least one title (e.g. brand_title_en, brand_title_ar).']],
                'data' => $data,
            ];

            return false;
        }
        $rules = [
            'brand_id' => ['nullable', 'integer', 'exists:vehicle_brands,id'],
            'brand_model_id' => ['nullable', 'integer', 'exists:vehicle_models,id'],
            'status' => ['required', 'integer', 'in:0,1'],
            'order' => ['required', 'integer', 'min:0'],
        ];
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $validator->errors()->toArray(),
                'data' => $data,
            ];

            return false;
        }

        if (! empty($data['model_translations']) && empty($data['brand_id'])) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['brand_id' => ['brand_id is required when importing model translations.']],
                'data' => $data,
            ];

            return false;
        }

        if (! empty($data['model_type_translations']) && empty($data['brand_model_id'])) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['brand_model_id' => ['brand_model_id is required when importing model type translations.']],
                'data' => $data,
            ];

            return false;
        }

        if (! empty($data['brand_id']) && ! empty($data['brand_model_id'])) {
            $model = VehicleModel::find((int) $data['brand_model_id']);
            if ($model && (int) $model->vehicle_brand_id !== (int) $data['brand_id']) {
                $this->stats['failed']++;
                $this->stats['errors'][] = [
                    'row' => $index + 2,
                    'errors' => ['brand_model_id' => ['brand_model_id does not belong to provided brand_id.']],
                    'data' => $data,
                ];

                return false;
            }
        }

        return true;
    }

    /**
     * Build translation array for Astrotomic: locale => [title, description, slug].
     * Fills missing locales from first available title.
     *
     * @param  array<string, string>  $translations  locale => title from file
     * @return array<string, array{title: string, description: ?string, slug: string}>
     */
    private function buildTranslationsFromMap(array $translations): array
    {
        $locales = $this->getSupportedLocales();
        $fallback = $translations['en'] ?? $translations['ar'] ?? (string) reset($translations);
        $out = [];
        foreach ($locales as $locale) {
            $title = $translations[$locale] ?? $fallback;
            $out[$locale] = ['title' => $title ?: '—', 'description' => null, 'slug' => ''];
        }

        return $out;
    }

    /**
     * Find entity by any of the given translation titles.
     *
     * @param  array<string, string>  $translations  locale => title
     */
    private function findBrandByTranslations(array $translations): ?VehicleBrand
    {
        if ($translations === []) {
            return null;
        }
        $titles = array_values($translations);

        return VehicleBrand::whereHas('translations', function ($q) use ($titles) {
            $q->whereIn('title', $titles);
        })->first();
    }

    /**
     * @param  array<string, string>  $translations
     */
    private function findOrCreateBrand(array $translations, int $status, int $order, ?int $brandId = null, bool &$rowHadSuppressedUpdate = false): array
    {
        if ($brandId) {
            $brand = VehicleBrand::find($brandId);
            if ($brand) {
                if ($translations !== []) {
                    if (! $this->override) {
                        $rowHadSuppressedUpdate = true;

                        return [$brand, false, false];
                    }
                    $brand->update(array_merge(
                        ['status' => $status, 'order' => $order],
                        $this->buildTranslationsFromMap($translations)
                    ));
                    $brand->refresh();
                }

                return [$brand, false, $translations !== []];
            }
        }

        $brand = $this->findBrandByTranslations($translations);
        if ($brand) {
            if ($translations !== []) {
                if (! $this->override) {
                    $rowHadSuppressedUpdate = true;

                    return [$brand, false, false];
                }
                $brand->update(array_merge(
                    ['status' => $status, 'order' => $order],
                    $this->buildTranslationsFromMap($translations)
                ));
                $brand->refresh();

                return [$brand, false, true];
            }

            return [$brand, false, false];
        }
        $payload = array_merge(
            [
                'status' => $status,
                'order' => $order,
            ],
            $this->buildTranslationsFromMap($translations)
        );
        $created = VehicleBrand::create($payload);

        return [$created, true, false];
    }

    /**
     * @param  array<string, string>  $translations
     */
    private function findModelByTranslations(array $translations, int $brandId): ?VehicleModel
    {
        if ($translations === []) {
            return null;
        }
        $titles = array_values($translations);

        return VehicleModel::where('vehicle_brand_id', $brandId)
            ->whereHas('translations', function ($q) use ($titles) {
                $q->whereIn('title', $titles);
            })->first();
    }

    /**
     * @param  array<string, string>  $translations
     */
    private function findOrCreateModel(array $translations, int $brandId, int $status, int $order, ?int $modelId = null, bool &$rowHadSuppressedUpdate = false): array
    {
        if ($modelId) {
            $model = VehicleModel::find($modelId);
            if ($model) {
                if ($translations !== []) {
                    if (! $this->override) {
                        $rowHadSuppressedUpdate = true;

                        return [$model, false, false];
                    }
                    $model->update(array_merge(
                        ['vehicle_brand_id' => $brandId, 'status' => $status, 'order' => $order],
                        $this->buildTranslationsFromMap($translations)
                    ));
                    $model->refresh();
                }

                return [$model, false, $translations !== []];
            }
        }

        $model = $this->findModelByTranslations($translations, $brandId);
        if ($model) {
            if ($translations !== []) {
                if (! $this->override) {
                    $rowHadSuppressedUpdate = true;

                    return [$model, false, false];
                }
                $model->update(array_merge(
                    ['vehicle_brand_id' => $brandId, 'status' => $status, 'order' => $order],
                    $this->buildTranslationsFromMap($translations)
                ));
                $model->refresh();

                return [$model, false, true];
            }

            return [$model, false, false];
        }
        $payload = array_merge(
            [
                'vehicle_brand_id' => $brandId,
                'status' => $status,
                'order' => $order,
            ],
            $this->buildTranslationsFromMap($translations)
        );
        $created = VehicleModel::create($payload);

        return [$created, true, false];
    }

    /**
     * @param  array<string, string>  $translations
     */
    private function findModelTypeByTranslations(array $translations, int $modelId): ?VehicleModelType
    {
        if ($translations === []) {
            return null;
        }
        $titles = array_values($translations);

        return VehicleModelType::where('vehicle_model_id', $modelId)
            ->whereHas('translations', function ($q) use ($titles) {
                $q->whereIn('title', $titles);
            })->first();
    }

    /**
     * @param  array<string, string>  $translations
     */
    private function findOrCreateModelType(array $translations, int $modelId, int $brandId, int $status, int $order, bool &$rowHadSuppressedUpdate = false): array
    {
        $type = $this->findModelTypeByTranslations($translations, $modelId);
        if ($type) {
            if ($translations !== []) {
                if (! $this->override) {
                    $rowHadSuppressedUpdate = true;

                    return [$type, false, false];
                }
                $type->update(array_merge(
                    [
                        'vehicle_brand_id' => $brandId,
                        'vehicle_model_id' => $modelId,
                        'status' => $status,
                        'order' => $order,
                    ],
                    $this->buildTranslationsFromMap($translations)
                ));
                $type->refresh();

                return [$type, false, true];
            }

            return [$type, false, false];
        }
        $payload = array_merge(
            [
                'vehicle_brand_id' => $brandId,
                'vehicle_model_id' => $modelId,
                'status' => $status,
                'order' => $order,
            ],
            $this->buildTranslationsFromMap($translations)
        );
        $created = VehicleModelType::create($payload);

        return [$created, true, false];
    }

    private function logRowError(int $index, string $message, array $data): void
    {
        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $data,
        ];
        if (! $this->isDryRun()) {
            Log::warning('Vehicle brand/model/type import row failed', [
                'row' => $index + 2,
                'error' => $message,
                'data' => $data,
            ]);
        }
    }

    private function logChunkStats(int $chunkSize): void
    {
        if ($this->isDryRun()) {
            return;
        }

        Log::info('Vehicle brand/model/type import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->stats,
        ]);
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function getStats(): array
    {
        return $this->stats;
    }
}
