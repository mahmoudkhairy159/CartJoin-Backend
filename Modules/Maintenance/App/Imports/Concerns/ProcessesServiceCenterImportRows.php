<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\Maintenance\App\Models\ServiceCenter;

trait ProcessesServiceCenterImportRows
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

        $existing = $this->findExistingServiceCenter($data);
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
            $this->upsertServiceCenter($data);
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
        $hasTitle = $titleEn !== '' || $titleAr !== '' || $titleSingle !== '';
        $hasAddress = $address !== '';

        return ! $hasTitle && ! $hasAddress;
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

        return [
            'title_translations' => $titleTranslations,
            'is_periodic' => $this->parseBoolean($this->getRowValue($row, 'is_periodic', '0')),
            'is_critical' => $this->parseBoolean($this->getRowValue($row, 'is_critical', '0')),
            'status' => $this->parseBoolean($this->getRowValue($row, 'status', '1')) ? 1 : 0,
            'state_id' => $this->parseInt($this->getRowValue($row, 'state_id')),
            'city_id' => $this->parseInt($this->getRowValue($row, 'city_id')),
            'address' => $this->trim($this->getRowValue($row, 'address')),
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

        if (! $data['is_periodic'] && ! $data['is_critical']) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['service_types' => [__('maintenance::app.validation.at_least_one_service_type_required')]],
                'data' => $data,
            ];

            return false;
        }

        $rules = [
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'address' => ['required', 'string', 'min:5', 'max:255'],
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

    private function findExistingServiceCenter(array $data): ?ServiceCenter
    {
        $titles = array_values($data['title_translations']);

        return ServiceCenter::where('state_id', $data['state_id'])
            ->where('city_id', $data['city_id'])
            ->where('address', $data['address'])
            ->whereHas('translations', function ($q) use ($titles) {
                $q->whereIn('title', $titles);
            })->first();
    }

    private function upsertServiceCenter(array $data): void
    {
        $existing = $this->findExistingServiceCenter($data);

        $payload = array_merge(
            [
                'is_periodic' => $data['is_periodic'],
                'is_critical' => $data['is_critical'],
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
            ServiceCenter::create($payload);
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
            Log::warning('Service center import row failed', [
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

        Log::info('Service centers import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->stats,
        ]);
    }
}
