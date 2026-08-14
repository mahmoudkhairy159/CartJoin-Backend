<?php

declare(strict_types=1);

namespace Modules\User\App\Imports\Concerns;

use App\Support\PhoneNormalizer;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\User\App\Models\User;

trait ProcessesUserImportRows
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

    protected array $seenEmails = [];

    protected array $seenUsernames = [];

    protected array $seenPhones = [];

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

        $existingUser = $this->findExistingUser($data);

        if ($data['username'] === '' && $data['username_provided'] === false) {
            if ($existingUser) {
                $data['username'] = (string) $existingUser->username;
            } else {
                $base = $data['name'] !== '' ? $data['name'] : explode('@', (string) $data['email'])[0];
                $data['username'] = $this->generateUniqueUsername($base);
            }
        }

        if (! $this->validateRow($data, $index, $existingUser)) {
            return;
        }

        if ($existingUser && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($existingUser) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertUser($data, $existingUser));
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
        $tenantId = $this->tenantId ?? ($row->get('tenant_id') !== null ? (int) $row->get('tenant_id') : null);
        $phone = $this->normalizePhone($row->get('phone'));
        $normalizedPhone = PhoneNormalizer::normalizePhone($phone) ?? null;
        $phoneForValidation = $normalizedPhone !== null ? '+'.$normalizedPhone : $phone;

        return [
            'name' => $name,
            'username' => $username,
            'username_provided' => $usernameProvided,
            'email' => $email,
            'phone' => $phoneForValidation,
            'normalized_phone' => $normalizedPhone,
            'tenant_id' => $tenantId,
            'is_active' => $this->parseBoolean($row->get('status', '1')),
            'blocked' => $this->parseBoolean($row->get('blocked', '0')),
            'password' => $this->trimValue($row->get('password')),
            'preferable_language' => $this->trimValue($row->get('preferable_language', 'en')),
        ];
    }

    private function normalizeEmail(mixed $email): ?string
    {
        $normalized = strtolower(trim((string) $email));

        return $normalized === '' ? null : $normalized;
    }

    private function normalizePhone(mixed $phone): string
    {
        $phone = $this->normalizeNumericSymbols(trim((string) $phone));

        if ($phone === '') {
            return '';
        }

        if (str_starts_with($phone, '+')) {
            return preg_replace('/\s+/', '', $phone);
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if ($this->isInvalidLengthDigits($digits)) {
            $expandedScientific = $this->expandScientificNotation($phone);
            if ($expandedScientific !== null) {
                $digits = preg_replace('/\D+/', '', $expandedScientific);
            }
        }

        if ($digits === '') {
            return '';
        }

        // Normalize common international prefix forms:
        // 0020... => 20..., 02010... => 2010... (Excel/CSV often drops '+')
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '020') && strlen($digits) === 13) {
            $digits = substr($digits, 1);
        }

        if (! $this->isInvalidLengthDigits($digits)) {
            return '+'.$digits;
        }

        return $phone;
    }

    private function isInvalidLengthDigits(string $digits): bool
    {
        $length = strlen($digits);

        return $length < 10 || $length > 15;
    }

    private function normalizeNumericSymbols(string $value): string
    {
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $easternArabicIndic = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

        $value = str_replace($arabicIndic, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        $value = str_replace($easternArabicIndic, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);

        return str_replace('٫', '.', $value);
    }

    private function expandScientificNotation(string $value): ?string
    {
        $normalized = str_replace([',', ' '], ['.', ''], strtolower($value));

        if (preg_match('/^([+-]?)(\d+)(?:\.(\d+))?e([+-]?\d+)$/', $normalized, $matches) !== 1) {
            return null;
        }

        $integerPart = $matches[2];
        $fractionPart = $matches[3] ?? '';
        $exponent = (int) $matches[4];

        if ($exponent < 0) {
            return null;
        }

        $rawDigits = $integerPart.$fractionPart;
        $decimalIndex = strlen($integerPart);
        $targetIndex = $decimalIndex + $exponent;

        if ($targetIndex >= strlen($rawDigits)) {
            return $rawDigits.str_repeat('0', $targetIndex - strlen($rawDigits));
        }

        $expanded = substr($rawDigits, 0, $targetIndex).'.'.substr($rawDigits, $targetIndex);

        return preg_replace('/\D+/', '', $expanded);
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
            $baseUsername = $baseUsername.'_user';
        }

        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        $usersTableExists = Schema::hasTable('users');

        while (
            in_array($username, $this->seenUsernames, true)
            || ($usersTableExists && User::query()->where('username', $username)->exists())
        ) {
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

    private function parseBoolean(mixed $value): int
    {
        $value = strtolower(trim((string) $value));

        if (is_numeric($value)) {
            return (int) $value === 1 ? 1 : 0;
        }

        return in_array($value, ['active', '1', 'true', 'yes', 'enabled', 'blocked']) ? 1 : 0;
    }

    /**
     * BUG-002 — uniqueness is scoped to the row's trusted tenant (matching
     * the composite (tenant_id, identity) unique indexes) and, when a
     * candidate existing row was already resolved by findExistingUser(), that
     * exact row is ignored so `override=true` can update it instead of
     * failing validation against itself.
     */
    private function validateRow(array $data, int $index, ?User $existingUser): bool
    {
        $tenantId = $data['tenant_id'] ?? null;
        $ignoreId = $existingUser?->id;

        $usernameRule = Rule::unique('users', 'username');
        $emailRule = Rule::unique('users', 'email');
        $phoneRule = Rule::unique('users', 'phone');

        if ($tenantId !== null) {
            $usernameRule = $usernameRule->where('tenant_id', $tenantId);
            $emailRule = $emailRule->where('tenant_id', $tenantId);
            $phoneRule = $phoneRule->where('tenant_id', $tenantId);
        }

        if ($ignoreId !== null) {
            $usernameRule = $usernameRule->ignore($ignoreId);
            $emailRule = $emailRule->ignore($ignoreId);
            $phoneRule = $phoneRule->ignore($ignoreId);
        }

        $rules = [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:256',
                $usernameRule,
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                $emailRule,
            ],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                $phoneRule,
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'max:256',
            ],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'preferable_language' => ['nullable', 'string', 'max:10'],
        ];

        if ($this->tenantId === null) {
            $rules['tenant_id'] = [
                'required',
                'integer',
                'exists:tenants,id',
            ];
        } else {
            $rules['tenant_id'] = [
                'nullable',
                'integer',
                'exists:tenants,id',
            ];
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $this->recordRowFailure($index, $validator->errors()->toArray(), $data);

            return false;
        }

        // Same-tenant in-file duplicates only — an existing row resolved for
        // update/skip is a legitimate match, not a collision.
        $duplicateErrors = $existingUser ? [] : $this->validateInFileDuplicates($data);
        if ($duplicateErrors !== []) {
            $this->recordRowFailure($index, $duplicateErrors, $data);

            return false;
        }

        $this->rememberInFileUniqueValues($data);

        return true;
    }

    /**
     * SEC-004 — every diagnostics/log write for a failed row goes through
     * this single choke point so the plaintext password never reaches
     * `stats.errors` or the log stream.
     */
    private function recordRowFailure(int $index, array $errors, array $data): void
    {
        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => $errors,
            'data' => $this->redactSensitiveData($data),
        ];
    }

    /**
     * SEC-004 — recursively strips password-like values before data is
     * placed in stats/log context.
     */
    private function redactSensitiveData(array $data): array
    {
        $sensitiveKeys = ['password', 'password_confirmation', 'secret', 'token'];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->redactSensitiveData($value);

                continue;
            }

            if (in_array(strtolower((string) $key), $sensitiveKeys, true) && $value !== '' && $value !== null) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }

    private function validateInFileDuplicates(array $data): array
    {
        $errors = [];

        $emailKey = strtolower(trim((string) ($data['email'] ?? '')));
        if ($emailKey !== '' && isset($this->seenEmails[$emailKey])) {
            $errors['email'][] = 'The email has already been taken.';
        }

        $usernameKey = strtolower(trim((string) ($data['username'] ?? '')));
        if ($usernameKey !== '' && isset($this->seenUsernames[$usernameKey])) {
            $errors['username'][] = 'The username has already been taken.';
        }

        $phoneKey = $this->resolvePhoneDedupKey($data);
        if ($phoneKey !== '' && isset($this->seenPhones[$phoneKey])) {
            $errors['phone'][] = 'The phone has already been taken.';
        }

        return $errors;
    }

    private function rememberInFileUniqueValues(array $data): void
    {
        $emailKey = strtolower(trim((string) ($data['email'] ?? '')));
        if ($emailKey !== '') {
            $this->seenEmails[$emailKey] = true;
        }

        $usernameKey = strtolower(trim((string) ($data['username'] ?? '')));
        if ($usernameKey !== '') {
            $this->seenUsernames[$usernameKey] = true;
        }

        $phoneKey = $this->resolvePhoneDedupKey($data);
        if ($phoneKey !== '') {
            $this->seenPhones[$phoneKey] = true;
        }
    }

    private function resolvePhoneDedupKey(array $data): string
    {
        $normalized = trim((string) ($data['normalized_phone'] ?? ''));
        if ($normalized !== '') {
            return $normalized;
        }

        return preg_replace('/\D+/', '', (string) ($data['phone'] ?? '')) ?? '';
    }

    private function upsertUser(array $data, ?User $existingUser): void
    {
        if ($existingUser) {
            $this->updateUser($existingUser, $data);
            $this->stats['updated']++;
        } else {
            $this->createUser($data);
            $this->stats['created']++;
        }
    }

    /**
     * BUG-002 — scoped to the row's trusted tenant so an identity that only
     * exists in another tenant is never mistaken for an existing row (the
     * schema now allows the same identity to exist once per tenant).
     */
    private function findExistingUser(array $data): ?User
    {
        $tenantId = $data['tenant_id'] ?? null;

        if (! empty($data['email'])) {
            $user = User::query()
                ->where('email', $data['email'])
                ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
                ->first();
            if ($user) {
                return $user;
            }
        }

        if (! empty($data['username'])) {
            return User::query()
                ->where('username', $data['username'])
                ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
                ->first();
        }

        return null;
    }

    private function updateUser(User $user, array $data): void
    {
        if (! empty($data['normalized_phone'])) {
            $data['phone'] = $data['normalized_phone'];
        }

        $updateData = collect($data)->except(['password'])->toArray();

        if ($this->shouldUpdatePassword($data['password'] ?? '')) {
            $updateData['password'] = $data['password'];
        }

        if (! $user->phone_verified_at && ! empty($data['phone'])) {
            $updateData['phone_verified_at'] = now();
        }

        $user->update($updateData);
    }

    /**
     * SEC-001 — no deterministic fallback credential: an omitted password is
     * replaced with a cryptographically random, per-row one-time secret and
     * the account is forced through the password-setup flow before it can
     * log in (enforced in `Modules\Auth\App\Services\User\AuthService::login()`).
     * The phone is never auto-marked verified — ownership is unproven at
     * import time.
     */
    private function createUser(array $data): void
    {
        $passwordProvided = ! empty($data['password']);
        $data['password'] = $passwordProvided ? $data['password'] : Str::random(32);
        $data['must_change_password'] = 1;
        unset($data['phone_verified_at']);

        if (! empty($data['normalized_phone'])) {
            $data['phone'] = $data['normalized_phone'];
        }

        User::create($data);
    }

    private function shouldUpdatePassword(string $password): bool
    {
        if (empty($password)) {
            return false;
        }

        $defaultPasswords = ['password', 'password123', 'password456', 'password789'];

        return ! in_array(strtolower($password), $defaultPasswords);
    }

    private function logRowError(int $index, string $message, array $data): void
    {
        $redacted = $this->redactSensitiveData($data);

        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $redacted,
        ];

        if (! $this->isDryRun()) {
            Log::warning('User import row failed', [
                'row' => $index + 2,
                'error' => $message,
                'data' => $redacted,
            ]);
        }
    }

    /**
     * SEC-004 — `$this->stats['errors']` is already redacted at the point
     * each failure is recorded (see `recordRowFailure()` / `logRowError()`),
     * so serializing the whole stats array here is safe.
     */
    private function logChunkStats(int $chunkSize): void
    {
        if ($this->isDryRun()) {
            return;
        }

        Log::info('Users import chunk processed', [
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
