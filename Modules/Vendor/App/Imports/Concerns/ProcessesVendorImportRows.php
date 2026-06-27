<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Vendor\App\Models\Vendor;

/**
 * Shared row-processing logic for the vendor import (real run) and its
 * synchronous dry-run preview. Vendors are matched by email/phone/slug.
 *
 * Translatable `name`/`description` columns are read per supported locale
 * (e.g. `name_en`, `description_ar`); the base columns (slug, email, phone,
 * website, is_active) live on `vendors`.
 */
trait ProcessesVendorImportRows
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

        $vendor = $this->findExistingVendor($data);
        if ($vendor && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($vendor) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertVendor($data));
    }

    private function isEmptyRow(Collection $row): bool
    {
        return $row->filter(fn ($value) => ! empty(trim((string) $value)))->isEmpty();
    }

    private function normalizeRowData(Collection $row): array
    {
        $supportedLocales = $this->getSupportedLocales();
        $translations = [];

        foreach ($supportedLocales as $locale) {
            $name = $this->trimValue($row->get("name_$locale") ?? $row->get('name', ''));
            $description = $this->trimValue($row->get("description_$locale") ?? $row->get('description', ''));
            $translations[$locale] = [
                'name' => $name,
                'description' => $description !== '' ? $description : null,
            ];
        }

        return [
            'translations' => $translations,
            'slug' => $this->trimValue($row->get('slug')),
            'email' => $this->normalizeEmail($row->get('email', '')),
            'phone' => $this->normalizePhone($row->get('phone')),
            'website' => $this->trimValue($row->get('website')),
            'is_active' => (string) $this->parseStatus($row->get('status', '1')),
        ];
    }

    private function getSupportedLocales(): array
    {
        if (function_exists('core') && core()) {
            return core()->getSupportedLanguagesKeys();
        }

        return ['en'];
    }

    private function normalizeEmail(mixed $email): string
    {
        $value = trim((string) $email);

        return $value === '' ? '' : strtolower($value);
    }

    private function parseStatus(mixed $value): int
    {
        $value = strtolower(trim((string) $value));

        if (is_numeric($value)) {
            return (int) $value === 1 ? 1 : 0;
        }

        return in_array($value, ['active', '1', 'true', 'yes', 'enabled'], true) ? 1 : 0;
    }

    private function trimValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function normalizePhone(mixed $phone): string
    {
        $phone = trim((string) $phone);

        if ($phone === '') {
            return '';
        }

        if (str_starts_with($phone, '+')) {
            return preg_replace('/\s+/', '', $phone);
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return '';
        }

        $length = strlen($digits);
        if ($length >= 10 && $length <= 15) {
            return '+'.$digits;
        }

        return $phone;
    }

    private function validateRow(array $data, int $index): bool
    {
        $existingVendor = $this->findExistingVendor($data);

        $rules = $this->buildValidationRules($existingVendor);

        $flatData = array_merge($data, [
            'name' => $data['translations'][array_key_first($data['translations'])]['name'] ?? '',
        ]);

        $validator = Validator::make($flatData, $rules);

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

    private function buildValidationRules(?Vendor $existingVendor): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'string', 'in:0,1'],
        ];

        $slugRule = ['nullable', 'string', 'max:255'];
        $emailRule = ['nullable', 'email', 'max:255'];

        if ($existingVendor) {
            $slugRule[] = Rule::unique('vendors', 'slug')->ignore($existingVendor->id);
            $emailRule[] = Rule::unique('vendors', 'email')->ignore($existingVendor->id);
            $rules['phone'] = ['nullable', 'string', 'regex:/^\+\d{10,15}$/', Rule::unique('vendors', 'phone')->ignore($existingVendor->id)];
        } else {
            $slugRule[] = 'unique:vendors,slug';
            $emailRule[] = 'unique:vendors,email';
            $rules['phone'] = ['nullable', 'string', 'regex:/^\+\d{10,15}$/', 'unique:vendors,phone'];
        }

        $rules['slug'] = $slugRule;
        $rules['email'] = $emailRule;
        $rules['website'] = ['nullable', 'string', 'max:255'];

        return $rules;
    }

    private function findExistingVendor(array $data): ?Vendor
    {
        if (! empty($data['email'])) {
            $vendor = Vendor::where('email', $data['email'])->first();
            if ($vendor) {
                return $vendor;
            }
        }

        if (! empty($data['slug'])) {
            $vendor = Vendor::where('slug', $data['slug'])->first();
            if ($vendor) {
                return $vendor;
            }
        }

        if (! empty($data['phone'])) {
            return Vendor::where('phone', $data['phone'])->first();
        }

        return null;
    }

    private function upsertVendor(array $data): void
    {
        $vendor = $this->findExistingVendor($data);

        if ($vendor) {
            $this->updateVendor($vendor, $data);
            $this->stats['updated']++;
        } else {
            $this->createVendor($data);
            $this->stats['created']++;
        }
    }

    private function createVendor(array $data): void
    {
        $payload = [
            'slug' => $data['slug'] ?: $this->generateUniqueSlug($data['translations']),
            'is_active' => (int) $data['is_active'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?: null,
            'website' => $data['website'] ?: null,
        ];

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = $translation;
        }

        Vendor::create($payload);
    }

    private function updateVendor(Vendor $vendor, array $data): void
    {
        $payload = [
            'is_active' => (int) $data['is_active'],
            'website' => $data['website'] ?: null,
        ];

        if (! empty($data['phone'])) {
            $payload['phone'] = $data['phone'];
        }

        if (! empty($data['slug'])) {
            $payload['slug'] = $data['slug'];
        }

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = $translation;
        }

        $vendor->update($payload);
    }

    private function generateUniqueSlug(array $translations): string
    {
        $firstName = $translations[array_key_first($translations)]['name'] ?? 'vendor';
        $baseSlug = Str::slug($firstName) ?: 'vendor';
        $baseSlug = substr($baseSlug, 0, 245);
        $slug = $baseSlug;
        $counter = 1;

        while (Vendor::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        return $slug;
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
            Log::warning('Vendor import row failed', [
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

        Log::info('Vendors import chunk processed', [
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
