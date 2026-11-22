<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Models\BranchAddress;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Repositories\TenantBranchRepository;

trait ProcessesTenantBranchImportRows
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

        $branch = $this->findExistingBranch($data);
        if ($branch && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($branch) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertBranch($data));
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
            $name = $this->trimValue($row->get($nameKey) ?? $row->get('name') ?? $row->get('branch_name', ''));
            $translations[$locale] = ['name' => $name];
        }

        // `address` is translatable. A workbook may carry either per-locale
        // columns (`address_en`) or a single `address` column, which is then
        // applied to every locale — the same fallback the branch name already
        // uses.
        $addressTranslations = [];

        foreach ($supportedLocales as $locale) {
            $addressTranslations[$locale] = [
                'address' => $this->trimValue($row->get('address_'.$locale) ?? $row->get('address', '')),
            ];
        }

        return [
            'translations' => $translations,
            'branch_id' => $this->parseTenantId($row->get('branch_id') ?? $row->get('id')),
            'tenant_id' => $this->parseTenantId($row->get('tenant_id')),
            'address' => [
                'translations' => $addressTranslations,
                'type' => $this->trimValue($row->get('type') ?? $row->get('address_type', '')),
                'phone' => $this->trimValue($row->get('address_phone', '')),
                'latitude' => $this->trimValue($row->get('latitude') ?? $row->get('branch_latitude')),
                'longitude' => $this->trimValue($row->get('longitude') ?? $row->get('branch_longitude')),
                'city_id' => $this->trimValue($row->get('city_id', '')),
                'state_id' => $this->trimValue($row->get('state_id', '')),
                'country_id' => $this->trimValue($row->get('country_id', '')),
                'postal_code' => $this->trimValue($row->get('postal_code', '')),
            ],
            'phone' => $this->normalizePhone($row->get('phone') ?? $row->get('branch_phone')),
            'email' => $this->normalizeEmail($row->get('email') ?? $row->get('branch_email', '')),
        ];
    }

    private function getSupportedLocales(): array
    {
        if (function_exists('core') && core()) {
            return core()->getSupportedLanguagesKeys();
        }

        return ['en'];
    }

    private function parseTenantId(mixed $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function trimValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function normalizeEmail(mixed $email): string
    {
        $value = trim((string) $email);

        return $value === '' ? '' : strtolower($value);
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
        $existingBranch = $this->findExistingBranch($data);

        $rules = $this->buildValidationRules($existingBranch, $data['tenant_id']);

        // Validate one representative locale per translatable field — the
        // import applies the same fallback to every locale, so if the first
        // one is valid they all are.
        $addressTranslations = $data['address']['translations'] ?? [];
        $firstAddressLocale = $addressTranslations === [] ? null : array_key_first($addressTranslations);

        $flatData = array_merge($data, [
            'name' => $data['translations'][array_key_first($data['translations'])]['name'] ?? '',
            'address' => array_merge($data['address'], [
                'address' => $firstAddressLocale === null
                    ? ''
                    : ($addressTranslations[$firstAddressLocale]['address'] ?? ''),
            ]),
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

    private function buildValidationRules(?TenantBranch $existingBranch, ?int $tenantId): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'address' => ['required', 'array'],
            'address.address' => ['required', 'string', 'max:5000'],
            'address.latitude' => ['required', 'numeric', 'between:-90,90'],
            'address.longitude' => ['required', 'numeric', 'between:-180,180'],
            'phone' => ['nullable', 'string', 'regex:/^\+\d{10,15}$/', 'max:255'],
        ];

        $emailRule = ['nullable', 'email', 'max:255'];

        // Per-tenant name uniqueness (translatable). A branch name must be
        // unique within a tenant; branch uniqueness is enforced via the
        // translations table joined on tenant_id.
        if ($tenantId) {
            $rules['name'][] = function (string $attribute, mixed $value, \Closure $fail) use ($tenantId, $existingBranch) {
                $query = DB::table('tenant_branch_translations as tbt')
                    ->join('tenant_branches as tb', 'tb.id', '=', 'tbt.tenant_branch_id')
                    ->where('tbt.name', $value)
                    ->where('tbt.locale', app()->getLocale())
                    ->where('tb.tenant_id', $tenantId);

                if ($existingBranch) {
                    $query->where('tbt.tenant_branch_id', '!=', $existingBranch->id);
                }

                if ($query->exists()) {
                    $fail(__('tenant::app.admin.tenant_branches.validation.name-already-exists', ['name' => $value]));
                }
            };
        }

        $rules['email'] = $emailRule;

        return $rules;
    }

    private function findExistingBranch(array $data): ?TenantBranch
    {
        if (empty($data['tenant_id'])) {
            return null;
        }

        $query = TenantBranch::where('tenant_id', $data['tenant_id']);
        if ($data['branch_id'] !== null) {
            return $query->findOrFail($data['branch_id']);
        }

        foreach ($data['translations'] as $locale => $translation) {
            if ($translation['name'] !== '') {
                $query->whereTranslation('name', $translation['name'], $locale);
            }
        }

        return $query->first();
    }

    private function upsertBranch(array $data): void
    {
        $repository = app(TenantBranchRepository::class);
        $repository->lockTenant((int) $data['tenant_id']);
        $branch = $this->findExistingBranch($data);
        if ($branch && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }
        $repository->assertNamesAvailable((int) $data['tenant_id'], $data['translations'], $branch?->id);

        if ($branch) {
            $this->updateBranch($branch, $data);
            $this->stats['updated']++;
        } else {
            $this->createBranch($data);
            $this->stats['created']++;
        }
    }

    private function createBranch(array $data): void
    {
        $payload = [
            'tenant_id' => (int) $data['tenant_id'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ?: null,
        ];

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = ['name' => $translation['name']];
        }

        $branch = TenantBranch::create($payload);

        $this->upsertBranchAddress($branch, $data['address']);
    }

    private function updateBranch(TenantBranch $branch, array $data): void
    {
        $payload = [
            'tenant_id' => (int) $data['tenant_id'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ?: null,
        ];

        foreach ($data['translations'] as $locale => $translation) {
            $payload[$locale] = ['name' => $translation['name']];
        }

        $branch->update($payload);

        $this->upsertBranchAddress($branch, $data['address']);
    }

    /**
     * Create or update the branch's single address row (1:1). The address's
     * tenant_id is copied from the owning branch so it can never escape its
     * tenant.
     */
    private function upsertBranchAddress(TenantBranch $branch, array $address): void
    {
        $attributes = [
            'tenant_id' => $branch->tenant_id,
            'latitude' => $address['latitude'] !== '' ? $address['latitude'] : null,
            'longitude' => $address['longitude'] !== '' ? $address['longitude'] : null,
        ];

        foreach (['type', 'phone', 'city_id', 'state_id', 'country_id', 'postal_code'] as $field) {
            if (array_key_exists($field, $address) && $address[$field] !== '') {
                $attributes[$field] = $address[$field];
            }
        }

        // Astrotomic's fill() consumes locale keys, so the translations ride
        // in the same attribute array as the plain columns.
        foreach ($address['translations'] ?? [] as $locale => $translation) {
            $attributes[$locale] = [
                'address' => $translation['address'] ?: null,
            ];
        }

        BranchAddress::updateOrCreate(
            ['branch_id' => $branch->id],
            $attributes
        );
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
            Log::warning('Tenant branch import row failed', [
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

        Log::info('Tenant branches import chunk processed', [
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
