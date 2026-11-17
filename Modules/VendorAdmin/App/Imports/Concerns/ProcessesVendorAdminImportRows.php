<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Imports\Concerns;

use App\Support\ImportPreviewResponse;
use App\Support\PhoneNormalizer;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Support\VendorAdminPasswordRules;

/**
 * Shared row-processing logic for the vendor admin import (real run) and its
 * synchronous dry-run preview.
 *
 * Spreadsheet columns: vendor_id, role_id, name, email, password, status
 * (active/inactive), is_owner (yes/no). Admins are matched by email.
 *
 * TENANCY-001/TENANCY-002: implementing classes expose a nullable
 * `$this->vendorId`. When set (vendor-portal import), every row is forced
 * onto that vendor regardless of what the spreadsheet's own `vendor_id`
 * column says, existing-admin lookups and role ownership are scoped to it,
 * and cross-vendor matches are treated as "no existing record" rather than
 * silently moved. When null (Platform Admin import), the row's own
 * `vendor_id` is trusted, matching the historically authorized cross-vendor
 * behavior of that surface — but role_id must still correlate to that same
 * vendor.
 */
trait ProcessesVendorAdminImportRows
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

    /**
     * Non-null for vendor-portal-scoped imports; null for the Platform Admin
     * surface, which trusts each row's own vendor_id column.
     */
    abstract protected function vendorId(): ?int;

    public function collection(Collection $rows): void
    {
        $this->stats['total'] += $rows->count();

        foreach ($rows as $index => $row) {
            $row = $row instanceof Collection ? $row : collect($row);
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

        $admin = $this->findExistingVendorAdmin($data);
        if ($admin && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($admin) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertVendorAdmin($data));
    }

    private function isEmptyRow(Collection $row): bool
    {
        return $row->filter(fn ($value) => ! empty(trim((string) $value)))->isEmpty();
    }

    private function normalizeRowData(Collection $row): array
    {
        return [
            // TENANCY-001: the acting vendor (when known) always wins over
            // whatever the spreadsheet's own vendor_id column contains.
            'vendor_id' => $this->vendorId() ?? $this->parseInt($row->get('vendor_id')),
            'role_id' => $this->parseInt($row->get('role_id')),
            'name' => trim((string) ($row->get('name') ?? '')),
            'email' => $this->normalizeEmail($row->get('email', '')) ?: null,
            'phone' => PhoneNormalizer::normalizePhone((string) $row->get('phone', '')) ?? (string) $row->get('phone', ''),
            'password' => trim((string) ($row->get('password') ?? '')),
            'is_active' => (string) $this->parseStatus($row->get('status', '1')),
            'is_owner' => (string) $this->parseBoolean($row->get('is_owner', '0')),
        ];
    }

    private function parseInt(mixed $value): ?int
    {
        $value = trim((string) $value);

        return $value === '' || ! is_numeric($value) ? null : (int) $value;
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

    private function parseBoolean(mixed $value): int
    {
        $value = strtolower(trim((string) $value));

        return in_array($value, ['1', 'true', 'yes', 'owner'], true) ? 1 : 0;
    }

    private function validateRow(array $data, int $index): bool
    {
        $existingAdmin = $this->findExistingVendorAdmin($data);

        $rules = $this->buildValidationRules($existingAdmin, $data);

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $validator->errors()->toArray(),
                // SEC-002: redact plaintext password material at the earliest
                // point captured row data enters stats.
                'data' => ImportPreviewResponse::redactSensitiveImportRow($data),
            ];

            return false;
        }

        return true;
    }

    private function buildValidationRules(?VendorAdmin $existingAdmin, array $data): array
    {
        // TENANCY-001: a forced vendor scope is never trusted from the row;
        // for the Platform Admin surface the row's own vendor_id is the
        // acting vendor for role correlation purposes.
        $actingVendorId = $this->vendorId() ?? $data['vendor_id'];

        $rules = [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'is_active' => ['required', 'string', 'in:0,1'],
            'is_owner' => ['required', 'string', 'in:0,1'],
            // TENANCY-002: role must belong to the same vendor as the row.
            'role_id' => ['nullable', 'integer', Rule::exists('vendor_roles', 'id')->where('vendor_id', $actingVendorId)],
        ];

        if ($existingAdmin) {
            $rules['email'] = ['nullable', 'email', 'max:255', Rule::unique('vendor_admins', 'email')->ignore($existingAdmin->id)];
            // SEC-003: an updated row that supplies a password must meet the
            // same composition policy as the interactive APIs; omitting it
            // leaves the existing hash untouched.
            $rules['password'] = VendorAdminPasswordRules::rules(required: false);
        } else {
            $rules['email'] = ['nullable', 'email', 'max:255', 'unique:vendor_admins,email'];
            // SEC-003: a brand-new imported account can no longer be
            // provisioned with a bare `min:8` password — it must satisfy the
            // exact policy Store{VendorAdmin}Request already enforces.
            $rules['password'] = VendorAdminPasswordRules::rules(required: true);
        }

        $rules['phone'] = ['required', 'string', 'regex:/^\+?\d{10,14}$/', Rule::unique('vendor_admins', 'phone')->ignore($existingAdmin?->id)];

        return $rules;
    }

    private function findExistingVendorAdmin(array $data): ?VendorAdmin
    {
        if (empty($data['email']) && empty($data['phone'])) {
            return null;
        }

        $query = VendorAdmin::query()->where(function ($query) use ($data): void {
            if (! empty($data['phone'])) {
                $query->where('phone', $data['phone']);
            } else {
                $query->where('email', $data['email']);
            }
        });

        // TENANCY-001: a vendor-portal import must never treat another
        // vendor's account with the same email as "existing" — that would
        // let a vendor-scoped upsert silently move a foreign account onto
        // its own vendor. A cross-vendor email match becomes a validation
        // failure (unique:vendor_admins,email) instead.
        if ($this->vendorId() !== null) {
            $query->where('vendor_id', $this->vendorId());
        }

        return $query->first();
    }

    private function upsertVendorAdmin(array $data): void
    {
        $admin = $this->findExistingVendorAdmin($data);

        if ($admin) {
            $this->updateVendorAdmin($admin, $data);
            $this->stats['updated']++;
        } else {
            $this->createVendorAdmin($data);
            $this->stats['created']++;
        }
    }

    private function createVendorAdmin(array $data): void
    {
        $payload = [
            'vendor_id' => $data['vendor_id'],
            'role_id' => $data['role_id'],
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
            'is_active' => (int) $data['is_active'],
            'is_owner' => (int) $data['is_owner'],
        ];

        VendorAdmin::create($payload);
    }

    private function updateVendorAdmin(VendorAdmin $admin, array $data): void
    {
        $payload = [
            'phone' => $data['phone'],
            'email' => $data['email'],
            // TENANCY-001: a vendor-scoped import already forced this to the
            // acting vendor above; for the Platform Admin surface this is the
            // explicitly authorized cross-vendor reassignment path.
            'vendor_id' => $data['vendor_id'],
            'name' => $data['name'],
            'is_active' => (int) $data['is_active'],
            'is_owner' => (int) $data['is_owner'],
        ];

        if ($data['role_id'] !== null) {
            $payload['role_id'] = $data['role_id'];
        } elseif ((int) $data['vendor_id'] !== (int) $admin->vendor_id) {
            // TENANCY-002: a vendor reassignment without an explicit
            // (already vendor-correlated) role_id must not silently keep a
            // role owned by the previous vendor.
            $payload['role_id'] = null;
        }

        // Only update the password when one is explicitly provided in the row.
        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $admin->update($payload);
    }

    private function logRowError(int $index, string $message, array $data): void
    {
        // SEC-002: redact before this ever reaches stats.errors or a logger.
        $redactedData = ImportPreviewResponse::redactSensitiveImportRow($data);

        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $redactedData,
        ];

        if (! $this->isDryRun()) {
            Log::warning('Vendor admin import row failed', [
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

        Log::info('Vendor admins import chunk processed', [
            'chunk_size' => $chunkSize,
            // SEC-002: stats.errors already redacts row data at capture time
            // (validateRow()/logRowError()), so no plaintext password reaches
            // this log call.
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
