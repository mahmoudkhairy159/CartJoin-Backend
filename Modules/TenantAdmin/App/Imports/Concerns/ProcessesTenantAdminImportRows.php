<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Imports\Concerns;

use App\Support\ImportPreviewResponse;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ProcessesTenantAdminImportRows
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

        if (($this->filterRowsByTenantColumn ?? false) && (int) $row->get('tenant_id') !== (int) $this->tenantId) {
            $this->stats['skipped']++;

            return;
        }

        $data = $this->normalizeRowData($row);

        if ($data['username'] === '' && $data['username_provided'] === false) {
            $existingAdmin = $this->findExistingTenantAdmin($data);
            if ($existingAdmin) {
                $data['username'] = (string) $existingAdmin->username;
            } else {
                $base = $data['name'] !== '' ? $data['name'] : explode('@', (string) $data['email'])[0];
                $data['username'] = $this->generateUniqueUsername($base);
            }
        }

        if (! $this->validateRow($data, $index)) {
            return;
        }

        $existingAdmin = $this->findExistingTenantAdmin($data);
        if ($existingAdmin && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($existingAdmin) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertTenantAdmin($data));
    }

    private function isEmptyRow(Collection $row): bool
    {
        return $row->filter(fn ($value) => ! empty(trim((string) $value)))->isEmpty();
    }

    private function normalizeRowData(Collection $row): array
    {
        $name = $this->trimValue($row->get('name'));
        $email = $this->normalizeEmail($row->get('email', ''));
        $username = $this->normalizeUsername($row->get('username', ''));
        $usernameProvided = $username !== '';

        $tenantId = $this->tenantId ?? $this->parseInt($row->get('tenant_id'));

        return [
            'tenant_id' => $tenantId,
            'role_id' => $this->parseInt($row->get('role_id')),
            'name' => $name,
            'username' => $username,
            'username_provided' => $usernameProvided,
            'email' => $email,
            'phone' => $this->normalizePhone($row->get('phone')),
            'birth_date' => $this->parseBirthDate($row->get('birth_date')),
            'password' => $this->trimValue($row->get('password')),
            'is_active' => $this->parseStatus($row->get('status', '1')),
            'blocked' => $this->parseStatus($row->get('blocked', '0')),
        ];
    }

    private function normalizeEmail(mixed $email): string
    {
        return strtolower(trim((string) $email));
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

        // Remove all non-digits (Excel may strip '+', format as number, etc.)
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return '';
        }

        $length = strlen($digits);
        if ($length >= 10 && $length <= 15) {
            return '+'.$digits;
        }

        // Fallback: return original to let validation fail explicitly if invalid
        return $phone;
    }

    private function normalizeUsername(mixed $username): string
    {
        return trim((string) $username);
    }

    private function generateUniqueUsername(string $nameOrEmailLocalPart): string
    {
        $baseUsername = strtolower((string) preg_replace('/[^a-zA-Z0-9\\s]/', '', $nameOrEmailLocalPart));
        $baseUsername = (string) preg_replace('/\\s+/', '_', trim($baseUsername));

        if (strlen($baseUsername) < 6) {
            $baseUsername = $baseUsername.'_admin';
        }

        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        $adminsTableExists = Schema::hasTable('tenant_admins');

        while ($adminsTableExists && TenantAdmin::query()->where('username', $username)->exists()) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }

    private function trimValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function parseInt(mixed $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function parseBirthDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            try {
                $date = ExcelDate::excelToDateTimeObject((float) $value);

                return $date->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return $value;
    }

    private function parseStatus(mixed $value): int
    {
        $value = strtolower(trim((string) $value));
        if (is_numeric($value)) {
            return (int) $value === 1 ? 1 : 0;
        }

        return in_array($value, ['active', '1', 'true', 'yes', 'enabled'], true) ? 1 : 0;
    }

    private function validateRow(array $data, int $index): bool
    {
        $existing = $this->findExistingTenantAdmin($data);

        // REQ-028-003: role_id must belong to the importing tenant. The acting
        // tenant is the injected $this->tenantId for tenant-portal imports, or
        // the row's own tenant_id for admin imports (where tenant_id is read
        // from the file because the platform admin is cross-tenant by design).
        $actingTenantId = $this->tenantId ?? $data['tenant_id'];

        $rules = [
            'role_id' => ['required', 'integer', Rule::exists('tenant_roles', 'id')->where('tenant_id', $actingTenantId)],
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:256'],
            'email' => ['required', 'email:rfc,strict', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+\d{10,15}$/'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'password' => [
                // SEC-001: passwordless rows are only tolerated when updating an
                // existing admin (the current hash is preserved untouched). A
                // brand-new row MUST supply a strong password — no deterministic
                // fallback credential is ever substituted at persistence time.
                $existing ? 'nullable' : 'required',
                'string',
                'min:8',
                'max:256',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
        ];

        // For admin imports (no tenant context), tenant_id must be present in file.
        // For tenant portal imports (tenantId injected), we already know it and don't trust the file.
        if ($this->tenantId === null) {
            $rules['tenant_id'] = ['required', 'integer', 'exists:tenants,id'];
        } else {
            $rules['tenant_id'] = ['nullable', 'integer', 'exists:tenants,id'];
        }

        // REQ-028-005: uniqueness is per-tenant (matches the DB composite
        // uniques), scoped to the acting tenant. A foreign-tenant match is NOT
        // a conflict — it becomes a brand-new create for the importing tenant.
        if ($existing) {
            $rules['username'][] = Rule::unique('tenant_admins', 'username')->where('tenant_id', $actingTenantId)->ignore($existing->id);
            $rules['email'][] = Rule::unique('tenant_admins', 'email')->where('tenant_id', $actingTenantId)->ignore($existing->id);
            $rules['phone'][] = Rule::unique('tenant_admins', 'phone')->where('tenant_id', $actingTenantId)->ignore($existing->id);
        } else {
            $rules['username'][] = Rule::unique('tenant_admins', 'username')->where('tenant_id', $actingTenantId);
            $rules['email'][] = Rule::unique('tenant_admins', 'email')->where('tenant_id', $actingTenantId);
            $rules['phone'][] = Rule::unique('tenant_admins', 'phone')->where('tenant_id', $actingTenantId);
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $validator->errors()->toArray(),
                // SEC-002: redact plaintext password material at the earliest
                // point it is captured for error accumulation, before it can
                // reach stats persistence or any logger.
                'data' => ImportPreviewResponse::redactSensitiveImportRow($data),
            ];

            return false;
        }

        return true;
    }

    /**
     * REQ-028-004 (CRITICAL): match existing admins ONLY within the importing
     * tenant. Uniqueness is composite-per-tenant, so two tenants may share an
     * email/username/phone; a foreign-tenant match must be treated as "no
     * existing record" → a new tenant-scoped row is created, never an update of
     * the other tenant's admin (which previously silently overwrote
     * role_id/is_active/blocked/password with no ownership check).
     */
    private function findExistingTenantAdmin(array $data): ?TenantAdmin
    {
        $tenantId = $this->tenantId ?? $data['tenant_id'] ?? null;
        if ($tenantId === null) {
            return null;
        }

        if (! empty($data['email'])) {
            $admin = TenantAdmin::where('tenant_id', $tenantId)->where('email', $data['email'])->first();
            if ($admin) {
                return $admin;
            }
        }
        if (! empty($data['username'])) {
            return TenantAdmin::where('tenant_id', $tenantId)->where('username', $data['username'])->first();
        }
        if (! empty($data['phone'])) {
            return TenantAdmin::where('tenant_id', $tenantId)->where('phone', $data['phone'])->first();
        }

        return null;
    }

    private function upsertTenantAdmin(array $data): void
    {
        $admin = $this->findExistingTenantAdmin($data);

        if ($admin) {
            $this->updateTenantAdmin($admin, $data);
            $this->stats['updated']++;
        } else {
            $this->createTenantAdmin($data);
            $this->stats['created']++;
        }
    }

    private function createTenantAdmin(array $data): void
    {
        // SEC-001: password is now `required` in validateRow() for new rows, so
        // by the time we reach persistence a strong, user-supplied password is
        // guaranteed to be present. No deterministic fallback credential is
        // ever substituted here.
        $data['birth_date'] = ! empty($data['birth_date']) ? $data['birth_date'] : null;
        if (empty($data['username'])) {
            $data['username'] = $this->generateUsername($data['name']);
        }

        TenantAdmin::create($data);
    }

    private function updateTenantAdmin(TenantAdmin $admin, array $data): void
    {
        $updateData = collect($data)->except(['password'])->toArray();
        if ($this->shouldUpdatePassword($data['password'] ?? '')) {
            $updateData['password'] = $data['password'];
        }
        $updateData['birth_date'] = ! empty($data['birth_date']) ? $data['birth_date'] : $admin->birth_date;

        $admin->update($updateData);
    }

    private function shouldUpdatePassword(string $password): bool
    {
        if (empty($password)) {
            return false;
        }
        $defaults = ['password', 'password123', 'password1!', 'password456', 'password789'];

        return ! in_array(strtolower($password), $defaults);
    }

    private function generateUsername(string $name): string
    {
        $base = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $base = preg_replace('/\s+/', '_', trim($base)) ?: 'tenant_admin';
        if (strlen($base) < 3) {
            $base .= '_'.substr(uniqid(), -4);
        }
        $username = substr($base, 0, 250);
        $counter = 1;
        while (TenantAdmin::where('username', $username)->exists()) {
            $username = substr($base, 0, 250 - strlen((string) $counter) - 1).'_'.$counter;
            $counter++;
        }

        return $username;
    }

    private function logRowError(int $index, string $message, array $data): void
    {
        // SEC-002: redact plaintext password material before it is stored in
        // stats.errors or passed to any Log:: call — this is the earliest
        // boundary at which raw (possibly un-normalized) row data is captured.
        $redactedData = ImportPreviewResponse::redactSensitiveImportRow($data);

        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $redactedData,
        ];
        if (! $this->isDryRun()) {
            Log::warning('Tenant admin import row failed', [
                'row' => $index + 2,
                'error' => $message,
                'data' => $redactedData,
            ]);
        }
    }

    private function logChunkStats(int $chunkSize): void
    {
        if ($this->isDryRun()) {
            return;
        }

        Log::info('Tenant admins import chunk processed', [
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
