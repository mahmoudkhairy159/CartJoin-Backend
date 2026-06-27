<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\VendorAdmin\App\Models\VendorAdmin;

/**
 * Shared row-processing logic for the vendor admin import (real run) and its
 * synchronous dry-run preview.
 *
 * Spreadsheet columns: vendor_id, role_id, name, email, password, status
 * (active/inactive), is_owner (yes/no). Admins are matched by email.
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
            'vendor_id' => $this->parseInt($row->get('vendor_id')),
            'role_id' => $this->parseInt($row->get('role_id')),
            'name' => trim((string) ($row->get('name') ?? '')),
            'email' => $this->normalizeEmail($row->get('email', '')),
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

        $rules = $this->buildValidationRules($existingAdmin);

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

    private function buildValidationRules(?VendorAdmin $existingAdmin): array
    {
        $rules = [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'is_active' => ['required', 'string', 'in:0,1'],
            'is_owner' => ['required', 'string', 'in:0,1'],
        ];

        if ($existingAdmin) {
            $rules['email'] = ['required', 'email', 'max:255', Rule::unique('vendor_admins', 'email')->ignore($existingAdmin->id)];
        } else {
            $rules['email'] = ['required', 'email', 'max:255', 'unique:vendor_admins,email'];
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        $rules['role_id'] = ['nullable', 'integer', 'exists:vendor_roles,id'];

        return $rules;
    }

    private function findExistingVendorAdmin(array $data): ?VendorAdmin
    {
        if (! empty($data['email'])) {
            return VendorAdmin::where('email', $data['email'])->first();
        }

        return null;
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
            'password' => $data['password'],
            'is_active' => (int) $data['is_active'],
            'is_owner' => (int) $data['is_owner'],
        ];

        VendorAdmin::create($payload);
    }

    private function updateVendorAdmin(VendorAdmin $admin, array $data): void
    {
        $payload = [
            'vendor_id' => $data['vendor_id'],
            'name' => $data['name'],
            'is_active' => (int) $data['is_active'],
            'is_owner' => (int) $data['is_owner'],
        ];

        if ($data['role_id'] !== null) {
            $payload['role_id'] = $data['role_id'];
        }

        // Only update the password when one is explicitly provided in the row.
        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $admin->update($payload);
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
            Log::warning('Vendor admin import row failed', [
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

        Log::info('Vendor admins import chunk processed', [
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
