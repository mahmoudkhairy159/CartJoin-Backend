<?php

declare(strict_types=1);

namespace Modules\Admin\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Admin\App\Exceptions\AdminPrivilegeDeniedException;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Services\AdminPrivilegePolicy;
use Modules\Admin\App\Support\AdminPasswordRules;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ProcessesAdminImportRows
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
     * Optional authenticated importer id (SEC-002). Null skips HTTP-actor
     * checks only for direct test/system invocation of the import class.
     */
    abstract protected function actorAdminId(): ?int;

    public function collection(Collection $rows): void
    {
        $this->stats['total'] += $rows->count();

        foreach ($rows as $index => $row) {
            // A `ToCollection` reader hands each row over as a plain array, not
            // a Collection, and everything below this line reads it with
            // `get()`/`filter()`. Without this the row handler raised a
            // TypeError on **every** row, which `collection()` caught and
            // logged as a failed row — so an import reported "all rows failed"
            // and a preview reported the same, with nothing to point at.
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

        $admin = $this->findExistingAdmin($data);
        if ($admin && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if (! $this->assertImportPrivilege($data, $admin, $index)) {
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

        DB::transaction(fn () => $this->upsertAdmin($data));
    }

    private function isEmptyRow(Collection $row): bool
    {
        return $row->filter(fn ($value) => ! empty(trim((string) $value)))->isEmpty();
    }

    private function normalizeRowData(Collection $row): array
    {
        $email = $this->normalizeEmail($row->get('email', ''));
        $username = $this->normalizeUsername($row->get('username', ''), $email);

        return [
            'name' => $this->trimValue($row->get('name')),
            'username' => $username,
            'email' => $email,
            'phone' => $this->normalizePhone($row->get('phone')),
            'birth_date' => $this->parseBirthDate($row->get('birth_date')),
            'password' => $this->trimValue($row->get('password')),
            'is_active' => $this->parseIsActive($row->get('is_active', '1')),
            'blocked' => $this->parseIsActive($row->get('blocked', '0')),
            'role_id' => $this->parseRoleId($row->get('role_id')),
        ];
    }

    private function normalizeEmail(mixed $email): string
    {
        return strtolower(trim((string) $email));
    }

    private function normalizeUsername(mixed $username, string $email): string
    {
        $username = trim((string) $username);

        if (empty($username) && ! empty($email)) {
            return explode('@', $email)[0];
        }

        return $username;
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

    /**
     * Parse birth_date: support Excel serial date (numeric) or date string (Y-m-d).
     */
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

    private function parseIsActive(mixed $value): int
    {
        $value = strtolower(trim((string) $value));

        if (is_numeric($value)) {
            return (int) $value === 1 ? 1 : 0;
        }

        return in_array($value, ['active', '1', 'true', 'yes', 'enabled'], true) ? 1 : 0;
    }

    private function parseRoleId(mixed $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function validateRow(array $data, int $index): bool
    {
        $existingAdmin = $this->findExistingAdmin($data);

        $rules = [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+\d{10,15}$/'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            // SEC-005: same composition policy as Store/UpdateAdminRequest.
            // Empty password remains allowed so Str::password() can fill creates.
            'password' => AdminPasswordRules::rules(required: false, confirmed: false),
        ];

        if ($existingAdmin) {
            $rules['username'][] = Rule::unique('admins', 'username')->ignore($existingAdmin->id);
            $rules['email'][] = Rule::unique('admins', 'email')->ignore($existingAdmin->id);
            $rules['phone'][] = Rule::unique('admins', 'phone')->ignore($existingAdmin->id);
        } else {
            $rules['username'][] = 'unique:admins,username';
            $rules['email'][] = 'unique:admins,email';
            $rules['phone'][] = 'unique:admins,phone';
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $validator->errors()->toArray(),
                'data' => $this->redactSecrets($data),
            ];

            return false;
        }

        return true;
    }

    private function assertImportPrivilege(array $data, ?Admin $existing, int $index): bool
    {
        $actorId = $this->actorAdminId();
        if ($actorId === null) {
            return true;
        }

        $actor = Admin::query()->with('role')->find($actorId);
        $policy = app(AdminPrivilegePolicy::class);

        try {
            $role = Role::query()->findOrFail((int) $data['role_id']);
            $policy->assertCanAssignRole($actor, $role);

            if ($existing !== null) {
                $policy->assertCanUpdateAdmin($actor, $existing->loadMissing('role'), $data);
            }
        } catch (AdminPrivilegeDeniedException $e) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => ['privilege' => [$e->getMessage()]],
                'data' => $this->redactSecrets($data),
            ];

            return false;
        }

        return true;
    }

    private function findExistingAdmin(array $data): ?Admin
    {
        if (! empty($data['email'])) {
            $admin = Admin::where('email', $data['email'])->first();
            if ($admin) {
                return $admin;
            }
        }

        if (! empty($data['username'])) {
            return Admin::where('username', $data['username'])->first();
        }

        if (! empty($data['phone'])) {
            return Admin::where('phone', $data['phone'])->first();
        }

        return null;
    }

    private function upsertAdmin(array $data): void
    {
        $admin = $this->findExistingAdmin($data);

        if ($admin) {
            $this->updateAdmin($admin, $data);
            $this->stats['updated']++;
        } else {
            $this->createAdmin($data);
            $this->stats['created']++;
        }
    }

    private function createAdmin(array $data): void
    {
        // REQ-025-003: never assign a hardcoded/predictable literal. Laravel's
        // built-in Str::password() generates a secure random password (no project
        // precedent existed — see spec 025 clarifications). Two password-less
        // rows in the same batch therefore receive different credentials.
        $data['password'] = ! empty($data['password']) ? $data['password'] : Str::password();
        $data['birth_date'] = ! empty($data['birth_date']) ? $data['birth_date'] : null;

        Admin::create($data);
    }

    private function updateAdmin(Admin $admin, array $data): void
    {
        $updateData = collect($data)->except(['password'])->toArray();

        // SEC-005: supplied passwords already passed AdminPasswordRules; empty
        // means leave the existing hash untouched (no weak-default denylist).
        if (! empty($data['password'])) {
            $updateData['password'] = $data['password'];
        }

        $updateData['birth_date'] = ! empty($data['birth_date']) ? $data['birth_date'] : $admin->birth_date;

        $admin->update($updateData);
    }

    /**
     * SEC-004: strip credentials before any stats/error/log payload is built.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redactSecrets(array $data): array
    {
        foreach (['password', 'password_confirmation', 'token', 'secret', 'otp'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redactSecretsRecursive(array $payload): array
    {
        $redacted = $this->redactSecrets($payload);

        foreach ($redacted as $key => $value) {
            if (is_array($value)) {
                $redacted[$key] = $this->redactSecretsRecursive($value);
            }
        }

        return $redacted;
    }

    private function logRowError(int $index, string $message, array $data): void
    {
        $safeData = $this->redactSecrets($data);

        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $safeData,
        ];

        if (! $this->isDryRun()) {
            Log::warning('Admin import row failed', [
                'row' => $index + 2,
                'error' => $message,
                'data' => $safeData,
            ]);
        }
    }

    private function logChunkStats(int $chunkSize): void
    {
        if ($this->isDryRun()) {
            return;
        }

        Log::info('Admins import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->redactSecretsRecursive($this->stats),
        ]);
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function getStats(): array
    {
        return $this->redactSecretsRecursive($this->stats);
    }
}
