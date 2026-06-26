<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;

trait ProcessesTenantImportRows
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

        $tenant = $this->findExistingTenant($data);
        if ($tenant && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($tenant) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertTenant($data));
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
            $nameKey = 'name_'.$locale;
            $name = $this->trimValue($row->get($nameKey) ?? $row->get('name', ''));
            $translations[$locale] = ['name' => $name];
        }

        $type = $this->normalizeType($row->get('type', ''));
        $isActive = $this->parseStatus($row->get('status', '1'));

        return [
            'translations' => $translations,
            'code' => $this->trimValue($row->get('code')),
            'type' => $type,
            'is_active' => (string) $isActive,
            'email' => $this->normalizeEmail($row->get('email', '')),
            'phone' => $this->normalizePhone($row->get('phone')),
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

    private function normalizeType(mixed $value): int
    {
        $value = trim((string) $value);

        if (is_numeric($value)) {
            return (int) $value;
        }

        $map = [
            'retailer' => TenantTypeEnum::RETAILER->value,
            'wholesaler' => TenantTypeEnum::WHOLESALER->value,
            'manufacturer' => TenantTypeEnum::MANUFACTURER->value,
            'dropshipper' => TenantTypeEnum::DROPSHIPPER->value,
            'service_provider' => TenantTypeEnum::SERVICE_PROVIDER->value,
            'service provider' => TenantTypeEnum::SERVICE_PROVIDER->value,
            'franchise' => TenantTypeEnum::FRANCHISE->value,
        ];

        return $map[strtolower($value)] ?? TenantTypeEnum::default()->value;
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

        // Already in international format with plus
        if (str_starts_with($phone, '+')) {
            return preg_replace('/\s+/', '', $phone);
        }

        // Remove all non-digits (Excel may strip '+' or add formatting)
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return '';
        }

        $length = strlen($digits);
        if ($length >= 10 && $length <= 15) {
            return '+'.$digits;
        }

        // Fallback: return original so validation can still fail explicitly
        return $phone;
    }

    private function validateRow(array $data, int $index): bool
    {
        $existingTenant = $this->findExistingTenant($data);

        $rules = $this->buildValidationRules($existingTenant);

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

    private function buildValidationRules(?Tenant $existingTenant): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'integer', Rule::in(TenantTypeEnum::getValues())],
            'is_active' => ['required', 'string', 'in:0,1'],
            'phone' => [
                'required',
                'string',
                'regex:/^\+\d{10,15}$/',
            ],
        ];

        $codeRule = ['nullable', 'string', 'max:255'];
        $emailRule = ['nullable', 'email', 'max:255'];

        if ($existingTenant) {
            $codeRule[] = Rule::unique('tenants', 'code')->ignore($existingTenant->id);
            $emailRule[] = Rule::unique('tenants', 'email')->ignore($existingTenant->id);
            $rules['phone'][] = Rule::unique('tenants', 'phone')->ignore($existingTenant->id);
        } else {
            $codeRule[] = 'unique:tenants,code';
            $emailRule[] = 'unique:tenants,email';
            $rules['phone'][] = 'unique:tenants,phone';
        }

        $rules['code'] = $codeRule;
        $rules['email'] = $emailRule;

        return $rules;
    }

    private function findExistingTenant(array $data): ?Tenant
    {
        if (! empty($data['code'])) {
            $tenant = Tenant::where('code', $data['code'])->first();
            if ($tenant) {
                return $tenant;
            }
        }

        if (! empty($data['phone'])) {
            $tenant = Tenant::where('phone', $data['phone'])->first();
            if ($tenant) {
                return $tenant;
            }
        }

        if (! empty($data['email'])) {
            return Tenant::where('email', $data['email'])->first();
        }

        return null;
    }

    private function upsertTenant(array $data): void
    {
        $tenant = $this->findExistingTenant($data);

        if ($tenant) {
            $this->updateTenant($tenant, $data);
            $this->stats['updated']++;
        } else {
            $this->createTenant($data);
            $this->stats['created']++;
        }
    }

    private function createTenant(array $data): void
    {
        $payload = [
            'code' => $data['code'] ?: $this->generateUniqueCode($data['translations']),
            'type' => (int) $data['type'],
            'is_active' => (int) $data['is_active'],
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'],
        ];

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = ['name' => $translation['name']];
        }

        Tenant::create($payload);
    }

    private function updateTenant(Tenant $tenant, array $data): void
    {
        $payload = [
            'type' => (int) $data['type'],
            'is_active' => (int) $data['is_active'],
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'],
        ];

        if (! empty($data['code'])) {
            $payload['code'] = $data['code'];
        }

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = ['name' => $translation['name']];
        }

        $tenant->update($payload);
    }

    private function generateUniqueCode(array $translations): string
    {
        $firstName = $translations[array_key_first($translations)]['name'] ?? 'tenant';
        $baseCode = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $firstName));
        $baseCode = preg_replace('/\s+/', '_', trim($baseCode)) ?: 'tenant';

        if (strlen($baseCode) < 6) {
            $baseCode .= '_'.Str::random(4);
        }

        $baseCode = substr($baseCode, 0, 250);
        $code = $baseCode;
        $counter = 1;

        while (Tenant::where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 256 - strlen((string) $counter) - 1).'_'.$counter;
            $counter++;
        }

        return $code;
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
            Log::warning('Tenant import row failed', [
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

        Log::info('Tenants import chunk processed', [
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
