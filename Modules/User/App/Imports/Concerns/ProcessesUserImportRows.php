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
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Enums\UserTypeEnum;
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

    protected array $tenantTypesById = [];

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

        if ($data['username'] === '' && $data['username_provided'] === false) {
            $existingUser = $this->findExistingUser($data);
            if ($existingUser) {
                $data['username'] = (string) $existingUser->username;
            } else {
                $base = $data['name'] !== '' ? $data['name'] : explode('@', (string) $data['email'])[0];
                $data['username'] = $this->generateUniqueUsername($base);
            }
        }

        if (! $this->validateRow($data, $index)) {
            return;
        }

        $existingUser = $this->findExistingUser($data);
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

        DB::transaction(fn () => $this->upsertUser($data));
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
            'tenant_contract_id' => $row->get('tenant_contract_id') !== null && $row->get('tenant_contract_id') !== ''
                ? (int) $row->get('tenant_contract_id')
                : null,
            'type' => $row->get('type') !== null ? (int) $row->get('type') : null,
            'address' => $this->trimValue($row->get('address')),
            'address_latitude' => $row->get('address_latitude'),
            'address_longitude' => $row->get('address_longitude'),
            'status' => $this->parseBoolean($row->get('status', '1')),
            'blocked' => $this->parseBoolean($row->get('blocked', '0')),
            'allowed_to_send_special_trip_requests' => $this->parseBoolean($row->get('allowed_to_send_special_trip_requests', '1')),
            'allowed_to_send_dynamic_trip_requests' => $this->parseBoolean($row->get('allowed_to_send_dynamic_trip_requests', '1')),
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

    private function validateRow(array $data, int $index): bool
    {
        $rules = [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:256',
                Rule::unique('users', 'username'),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('users', 'phone'),
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'max:256',
            ],
            'address' => ['required', 'string', 'max:1000'],
            'address_latitude' => ['required', 'numeric', 'between:-90,90'],
            'address_longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'type' => [
                'required',
                'integer',
                Rule::in(UserTypeEnum::getValues()),
            ],
            'allowed_to_send_special_trip_requests' => ['required', 'integer', 'in:0,1'],
            'allowed_to_send_dynamic_trip_requests' => ['required', 'integer', 'in:0,1'],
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

        $tenantIdForContract = $data['tenant_id'] ?? $this->tenantId ?? 0;
        $rules['tenant_contract_id'] = [
            'required',
            'integer',
            Rule::exists('tenant_contracts', 'id')->where('tenant_id', $tenantIdForContract),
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

        $tenantTypeErrors = $this->validateUserTypeAgainstTenantType($data);
        if ($tenantTypeErrors !== []) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $tenantTypeErrors,
                'data' => $data,
            ];

            return false;
        }

        $duplicateErrors = $this->validateInFileDuplicates($data);
        if ($duplicateErrors !== []) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $duplicateErrors,
                'data' => $data,
            ];

            return false;
        }

        $this->rememberInFileUniqueValues($data);

        return true;
    }

    private function validateUserTypeAgainstTenantType(array $data): array
    {
        $tenantId = isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
        $userType = isset($data['type']) ? (int) $data['type'] : null;

        if ($tenantId === null || $userType === null) {
            return [];
        }

        $tenantType = $this->resolveTenantTypeById($tenantId);
        if ($tenantType === null) {
            return [];
        }

        if ($tenantType === TenantTypeEnum::CORPORATE->value && $userType !== UserTypeEnum::Employee->value) {
            return ['type' => [__('user::app.validation.corporate_tenant_employee_only')]];
        }

        if ($tenantType === TenantTypeEnum::SCHOOL->value && $userType !== UserTypeEnum::Student->value) {
            return ['type' => [__('user::app.validation.school_tenant_student_only')]];
        }

        return [];
    }

    private function resolveTenantTypeById(int $tenantId): ?int
    {
        if (array_key_exists($tenantId, $this->tenantTypesById)) {
            return $this->tenantTypesById[$tenantId];
        }

        $type = Tenant::query()
            ->whereKey($tenantId)
            ->value('type');

        $this->tenantTypesById[$tenantId] = $type !== null ? (int) $type : null;

        return $this->tenantTypesById[$tenantId];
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

    private function upsertUser(array $data): void
    {
        $user = $this->findExistingUser($data);

        if ($user) {
            $this->updateUser($user, $data);
            $this->stats['updated']++;
        } else {
            $this->createUser($data);
            $this->stats['created']++;
        }
    }

    private function findExistingUser(array $data): ?User
    {
        if (! empty($data['email'])) {
            $user = User::query()->where('email', $data['email'])->first();
            if ($user) {
                return $user;
            }
        }

        if (! empty($data['username'])) {
            return User::query()->where('username', $data['username'])->first();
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

    private function createUser(array $data): void
    {
        $data['password'] = ! empty($data['password']) ? $data['password'] : 'password123';
        $data['phone_verified_at'] = now();
        $data['must_change_password'] = true;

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
        $this->stats['failed']++;
        $this->stats['errors'][] = [
            'row' => $index + 2,
            'errors' => ['general' => [$message]],
            'data' => $data,
        ];

        if (! $this->isDryRun()) {
            Log::warning('User import row failed', [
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
