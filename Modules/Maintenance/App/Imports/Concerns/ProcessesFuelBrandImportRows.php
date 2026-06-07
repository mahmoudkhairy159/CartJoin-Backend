<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\Maintenance\App\Models\FuelBrand;

trait ProcessesFuelBrandImportRows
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

        $existing = $this->findExistingFuelBrand($data);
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
            $this->upsertFuelBrand($data);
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

    /** @return array<string, string> */
    private function readDescriptionTranslationsFromRow(Collection $row): array
    {
        $locales = $this->getSupportedLocales();
        $out = [];
        foreach ($locales as $locale) {
            $value = $this->trim($this->getRowValue($row, 'description_'.$locale));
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

        return $titleEn === '' && $titleAr === '' && $titleSingle === '';
    }

    private function trim(mixed $value): string
    {
        return trim((string) $value);
    }

    private function parseBoolean(mixed $value): bool
    {
        $v = strtolower(trim((string) $value));
        if (is_numeric($v)) {
            return (int) $v === 1;
        }

        return in_array($v, ['1', 'true', 'yes', 'on'], true);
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

        $descriptionTranslations = $this->readDescriptionTranslationsFromRow($row);
        if ($descriptionTranslations === []) {
            $single = $this->trim($this->getRowValue($row, 'description'));
            if ($single !== '') {
                foreach ($this->getSupportedLocales() as $locale) {
                    $descriptionTranslations[$locale] = $single;
                }
            }
        }

        return [
            'title_translations' => $titleTranslations,
            'description_translations' => $descriptionTranslations,
            'status' => $this->parseBoolean($this->getRowValue($row, 'status', '1')) ? 1 : 0,
        ];
    }

    /**
     * @param  array<string, string>  $titleTranslations
     * @param  array<string, string>  $descriptionTranslations
     * @return array<string, array{title: string, description: ?string}>
     */
    private function buildTranslationsForModel(array $titleTranslations, array $descriptionTranslations): array
    {
        $locales = $this->getSupportedLocales();
        $titleFallback = $titleTranslations['en'] ?? $titleTranslations['ar'] ?? (string) reset($titleTranslations);
        $out = [];
        foreach ($locales as $locale) {
            $title = $titleTranslations[$locale] ?? $titleFallback;
            $description = $descriptionTranslations[$locale] ?? $descriptionTranslations['en'] ?? $descriptionTranslations['ar'] ?? null;
            $out[$locale] = [
                'title' => $title ?: '—',
                'description' => $description !== '' ? $description : null,
            ];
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

        $rules = [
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

    private function findExistingFuelBrand(array $data): ?FuelBrand
    {
        $titles = array_values($data['title_translations']);

        return FuelBrand::whereHas('translations', function ($q) use ($titles) {
            $q->whereIn('title', $titles);
        })->first();
    }

    private function upsertFuelBrand(array $data): void
    {
        $existing = $this->findExistingFuelBrand($data);

        $translations = $this->buildTranslationsForModel(
            $data['title_translations'],
            $data['description_translations']
        );

        $payload = array_merge(
            ['status' => $data['status']],
            $translations
        );

        if ($existing) {
            $existing->update($payload);
            $this->stats['updated']++;
        } else {
            FuelBrand::create($payload);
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
            Log::warning('Fuel brand import row failed', [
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

        Log::info('Fuel brands import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->stats,
        ]);
    }
}
