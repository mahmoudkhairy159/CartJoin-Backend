<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\Maintenance\App\Models\GasStation;

trait ProcessesGasStationImportRows
{
    protected array $stats = [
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

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    /**
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        return $this->stats;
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

        $existing = $this->findExistingGasStation($data);
        if ($existing && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($existing) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(function () use ($data) {
            $this->upsertGasStation($data);
        });
    }

    private function getRowValue(Collection $row, string $key, mixed $default = ''): mixed
    {
        $alt = str_replace('_', '-', $key);

        return $row->get($key) ?? $row->get($alt) ?? $default;
    }

    private function getSupportedLocales(): array
    {
        if (function_exists('core') && core()) {
            return core()->getSupportedLanguagesKeys();
        }

        return ['en'];
    }

    /** @return array<string, string> */
    private function readTitleTranslationsFromRow(Collection $row): array
    {
        $locales = $this->getSupportedLocales();
        $out = [];
        foreach ($locales as $locale) {
            $value = $this->trim($this->getRowValue($row, 'title_'.$locale));
            if ($value !== '') {
                $out[$locale] = $value;
            }
        }

        return $out;
    }

    private function isEmptyRow(Collection $row): bool
    {
        $titleEn = $this->trim($this->getRowValue($row, 'title_en'));
        $titleAr = $this->trim($this->getRowValue($row, 'title_ar'));
        $titleSingle = $this->trim($this->getRowValue($row, 'title'));
        $address = $this->trim($this->getRowValue($row, 'address'));
        $fuelBrandId = $this->getRowValue($row, 'fuel_brand_id');
        $hasTitle = $titleEn !== '' || $titleAr !== '' || $titleSingle !== '';
        $hasAddress = $address !== '';
        $hasFuelBrand = (string) $fuelBrandId !== '';

        return ! $hasTitle && ! $hasAddress && ! $hasFuelBrand;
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

    private function parseBoolean(mixed $value): bool
    {
        $v = strtolower(trim((string) $value));
        if (is_numeric($v)) {
            return (int) $v === 1;
        }

        return in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    private function parseFloat(mixed $value): ?float
    {
        $v = trim((string) $value);

        return $v === '' ? null : (is_numeric($v) ? (float) $v : null);
    }

    private function normalizeRowData(Collection $row): array
    {
        $titleTranslations = $this->readTitleTranslationsFromRow($row);
        if ($titleTranslations === []) {
            $single = $this->trim($this->getRowValue($row, 'title'));
            if ($single !== '') {
                foreach ($this->getSupportedLocales() as $locale) {
                    $titleTranslations[$locale] = $single;
                }
            }
        }

        $address = $this->trim($this->getRowValue($row, 'address'));

        return [
            'title_translations' => $titleTranslations,
            'fuel_brand_id' => $this->parseInt($this->getRowValue($row, 'fuel_brand_id')),
            'is_petrol' => $this->parseBoolean($this->getRowValue($row, 'is_petrol', '0')),
            'is_gas' => $this->parseBoolean($this->getRowValue($row, 'is_gas', '0')),
            'status' => $this->parseBoolean($this->getRowValue($row, 'status', '1')) ? 1 : 0,
            'state_id' => $this->parseInt($this->getRowValue($row, 'state_id')),
            'city_id' => $this->parseInt($this->getRowValue($row, 'city_id')),
            'address' => $address === '' ? null : $address,
            'latitude' => $this->parseFloat($this->getRowValue($row, 'latitude')),
            'longitude' => $this->parseFloat($this->getRowValue($row, 'longitude')),
        ];
    }

    /**
     * @param  array<string, string>  $translations
     * @return array<string, array{title: string}>
     */
    private function buildTranslationsForModel(array $translations): array
    {
        $locales = $this->getSupportedLocales();
        $fallback = $translations['en'] ?? $translations['ar'] ?? (string) reset($translations);
        $out = [];
        foreach ($locales as $locale) {
            $title = $translations[$locale] ?? $fallback;
            $out[$locale] = ['title' => $title ?: '—'];
        }

        return $out;
    }

    private function validateRow(array $data, int $index): bool
    {
        if (empty($data['title_translations'])) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['title' => ['At least one title (e.g. title_en, title_ar or title) is required.']],
                'data' => $data,
            ];

            return false;
        }

        if (! $data['is_petrol'] && ! $data['is_gas']) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['fuel_types' => [__('maintenance::app.validation.at_least_one_fuel_type_required')]],
                'data' => $data,
            ];

            return false;
        }

        $rules = [
            'fuel_brand_id' => ['required', 'integer', 'exists:fuel_brands,id'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'address' => ['nullable', 'string', 'min:5', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'integer', 'in:0,1'],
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

        return true;
    }

    private function findExistingGasStation(array $data): ?GasStation
    {
        $titles = array_values($data['title_translations']);

        /**
         * With nullable state/city/address we can’t reliably identify a single record to update.
         * To prevent updating a random match, only attempt “find existing” when these fields are provided.
         */
        if (($data['state_id'] ?? null) === null || ($data['city_id'] ?? null) === null || ($data['address'] ?? null) === null) {
            return null;
        }

        return GasStation::where('fuel_brand_id', $data['fuel_brand_id'])
            ->where('state_id', $data['state_id'])
            ->where('city_id', $data['city_id'])
            ->where('address', $data['address'])
            ->whereHas('translations', function ($q) use ($titles) {
                $q->whereIn('title', $titles);
            })->first();
    }

    private function upsertGasStation(array $data): void
    {
        $existing = $this->findExistingGasStation($data);

        $payload = array_merge(
            [
                'fuel_brand_id' => $data['fuel_brand_id'],
                'is_petrol' => $data['is_petrol'],
                'is_gas' => $data['is_gas'],
                'status' => $data['status'],
                'state_id' => $data['state_id'],
                'city_id' => $data['city_id'],
                'address' => $data['address'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
            ],
            $this->buildTranslationsForModel($data['title_translations'])
        );

        if ($existing) {
            $existing->update($payload);
            $this->stats['updated']++;
        } else {
            GasStation::create($payload);
            $this->stats['created']++;
        }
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
            Log::warning('Gas station import row failed', [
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

        Log::info('Gas stations import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->stats,
        ]);
    }
}
