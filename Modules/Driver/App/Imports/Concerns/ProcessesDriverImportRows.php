<?php

declare(strict_types=1);

namespace Modules\Driver\App\Imports\Concerns;

use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;
use Modules\Driver\App\Enums\DriverStatus;
use Modules\Driver\App\Models\Driver;
use Modules\Driver\App\Models\DriverLicense;
use Modules\Driver\App\Models\DriverProfile;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ProcessesDriverImportRows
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

        if ($data['username'] === '' && $data['username_provided'] === false) {
            $existingDriver = $this->findExistingDriver($data);
            if ($existingDriver) {
                $data['username'] = (string) $existingDriver->username;
            } else {
                $base = $data['name'] !== '' ? $data['name'] : explode('@', (string) $data['email'])[0];
                $data['username'] = $this->generateUniqueUsername($base);
            }
        }

        if (! $this->validateRow($data, $index)) {
            return;
        }

        $existingDriver = $this->findExistingDriver($data);
        if ($existingDriver && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($existingDriver) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertDriver($data));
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
        $phone = $this->normalizePhone($row->get('phone'));
        $normalizedPhone = PhoneNormalizer::normalizePhone($phone) ?? null;
        $phoneForValidation = $normalizedPhone ?? $phone;

        return [
            'name' => $name,
            'username' => $username,
            'username_provided' => $usernameProvided,
            'email' => $email,
            'phone' => $phoneForValidation,
            'normalized_phone' => $normalizedPhone,
            'password' => $this->trimValue($row->get('password')),
            'status' => $this->parseBoolean($row->get('status', '1')),
            'blocked' => $this->parseBoolean($row->get('blocked', '0')),
            'preferable_language' => $this->trimValue($row->get('preferable_language', 'en')),
            'bio' => $this->nullableTrimValue($row->get('bio')),
            'address' => $this->nullableTrimValue($row->get('address')),
            'address_latitude' => $this->nullableFloat($row->get('address_latitude')),
            'address_longitude' => $this->nullableFloat($row->get('address_longitude')),
            'parking_address' => $this->nullableTrimValue($row->get('parking_address')),
            'parking_latitude' => $this->nullableFloat($row->get('parking_latitude')),
            'parking_longitude' => $this->nullableFloat($row->get('parking_longitude')),
            'nationality' => $this->nullableInt($row->get('nationality')),
            'national_id' => $this->nullableTrimValue($row->get('national_id')),
            'birthday' => $this->normalizeDateValue($row->get('birthday')),
            'emergency_contact' => $this->nullableTrimValue($row->get('emergency_contact')),
            'alternate_number' => $this->nullableTrimValue($row->get('alternate_number')),
            'home_area' => $this->nullableInt($row->get('home_area')),
            'license_number' => $this->nullableTrimValue($row->get('license_number')),
            'issue_date' => $this->normalizeDateValue($row->get('issue_date')),
            'expiry_date' => $this->normalizeDateValue($row->get('expiry_date')),
            'class' => FormatsDriverLicenseFields::formatLicenseClasses($row->get('class')),
            'plate_type' => FormatsDriverLicenseFields::normalizePlateTypeInts($row->get('plate_type')),
            'authority' => $this->nullableTrimValue($row->get('authority')),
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
        // 002010... => 2010..., 02010... => 2010...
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
            $baseUsername = $baseUsername.'_driver';
        }

        $baseUsername = substr($baseUsername, 0, 249);

        $username = $baseUsername;
        $counter = 1;

        $driversTableExists = Schema::hasTable('drivers');

        while (
            in_array($username, $this->seenUsernames, true)
            || ($driversTableExists && Driver::query()->where('username', $username)->exists())
        ) {
            $suffix = '_'.$counter;
            $maxLength = 255 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }

    private function trimValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function nullableTrimValue(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function normalizeDateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))
                    ->toDateString();
            }

            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return trim((string) $value);
        }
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
        $existingDriver = $this->findExistingDriver($data);
        $existingDriverId = $existingDriver?->id;
        $existingLicenseId = $existingDriver?->license?->id;
        $existingProfileId = $existingDriver?->profile?->id;

        $validator = Validator::make($data, [
            'name' => [
                'required',
                'string',
                'min:3',
                'max:100',
                'regex:/^[\pL\s]+$/u',
            ],
            'username' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('drivers', 'username')->ignore($existingDriverId),
            ],
            'email' => [
                'nullable',
                'email:rfc,strict',
                'max:255',
                Rule::unique('drivers', 'email')->ignore($existingDriverId),
            ],
            'phone' => [
                'required',
                'regex:/^\+?[0-9]{10,15}$/',
                Rule::unique('drivers', 'phone')->ignore($existingDriverId),
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'max:256',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'status' => [
                'required',
                'integer',
                Rule::in(DriverStatus::values()),
            ],
            'blocked' => [
                'required',
                'integer',
                'in:0,1',
            ],
            'preferable_language' => ['nullable', 'string', 'max:10'],
            'bio' => ['nullable', 'string', 'min:50', 'max:500'],
            'address' => ['nullable', 'string', 'min:5', 'max:500'],
            'address_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'address_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'parking_address' => ['required', 'string', 'min:5', 'max:255'],
            'parking_latitude' => ['required', 'numeric', 'between:-90,90'],
            'parking_longitude' => ['required', 'numeric', 'between:-180,180'],
            'nationality' => ['nullable', 'integer', 'exists:countries,id'],
            'national_id' => [
                'required',
                'regex:/^\d{14}$|^\d{16}$/',
                Rule::unique('driver_profiles', 'national_id')->ignore($existingProfileId),
            ],
            'birthday' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    try {
                        $birthday = Carbon::createFromFormat('Y-m-d', (string) $value);
                        if ($birthday->diffInYears(now()) < 18) {
                            $fail(__('driver::validation.birthday.min_age'));
                        }
                    } catch (\Exception) {
                        $fail(__('driver::validation.birthday.invalid'));
                    }
                },
            ],
            'emergency_contact' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'alternate_number' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'home_area' => ['required', 'integer', 'exists:cities,id'],
            'license_number' => [
                'required',
                'regex:/^\d{14,16}$/',
                Rule::unique('driver_licenses', 'license_number')->ignore($existingLicenseId),
            ],
            'issue_date' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    try {
                        $issueDate = Carbon::createFromFormat('Y-m-d', (string) $value);
                        if ($issueDate->isFuture()) {
                            $fail(__('driver::validation.issue_date.future'));
                        }
                    } catch (\Exception) {
                        $fail(__('driver::validation.issue_date.invalid'));
                    }
                },
            ],
            'expiry_date' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) use ($data) {
                    try {
                        $expiryDate = Carbon::createFromFormat('Y-m-d', (string) $value);
                        if ($expiryDate->isPast()) {
                            $fail(__('driver::validation.expiry_date.past'));

                            return;
                        }
                        if (! empty($data['issue_date'])) {
                            $issueDate = Carbon::createFromFormat('Y-m-d', (string) $data['issue_date']);
                            if ($expiryDate <= $issueDate) {
                                $fail(__('driver::validation.expiry_date.before_issue'));
                            }
                        }
                    } catch (\Exception) {
                        $fail(__('driver::validation.expiry_date.invalid'));
                    }
                },
            ],
            'class' => ['required', 'array', 'min:1'],
            'class.*' => ['integer', Rule::in(DriverLicenseClass::values())],
            'plate_type' => ['required', 'array', 'min:1'],
            'plate_type.*' => ['integer', Rule::in(DriverLicensePlateType::values())],
            'authority' => ['nullable', 'regex:/^[\pL\pN\s]+$/u'],
        ]);

        if ($validator->fails()) {
            $this->stats['failed']++;
            $this->stats['errors'][] = [
                'row' => $index + 2,
                'errors' => $validator->errors()->toArray(),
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

    private function upsertDriver(array $data): void
    {
        $driver = $this->findExistingDriver($data);

        if ($driver) {
            $this->updateDriver($driver, $data);
            $this->upsertDriverProfile($driver, $data);
            $this->upsertDriverLicense($driver, $data);
            $this->stats['updated']++;
        } else {
            $driver = $this->createDriver($data);
            $this->upsertDriverProfile($driver, $data);
            $this->upsertDriverLicense($driver, $data);
            $this->stats['created']++;
        }
    }

    private function findExistingDriver(array $data): ?Driver
    {
        if (! empty($data['email'])) {
            $driver = Driver::query()
                ->with(['profile', 'license'])
                ->where('email', $data['email'])
                ->first();
            if ($driver) {
                return $driver;
            }
        }

        if (! empty($data['username'])) {
            $driver = Driver::query()
                ->with(['profile', 'license'])
                ->where('username', $data['username'])
                ->first();
            if ($driver) {
                return $driver;
            }
        }

        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone !== '') {
            $normalizedPhone = $data['normalized_phone'] ?? null;
            $driver = Driver::query()
                ->with(['profile', 'license'])
                ->where(function ($query) use ($phone, $normalizedPhone) {
                    $query->where('phone', $phone);
                    if ($normalizedPhone !== null && $normalizedPhone !== '') {
                        $query->orWhere('normalized_phone', $normalizedPhone);
                    }
                })
                ->first();
            if ($driver) {
                return $driver;
            }
        }

        $nationalId = trim((string) ($data['national_id'] ?? ''));
        if ($nationalId !== '') {
            $driver = Driver::query()
                ->with(['profile', 'license'])
                ->whereHas('profile', fn ($query) => $query->where('national_id', $nationalId))
                ->first();
            if ($driver) {
                return $driver;
            }
        }

        $licenseNumber = trim((string) ($data['license_number'] ?? ''));
        if ($licenseNumber !== '') {
            $driver = Driver::query()
                ->with(['profile', 'license'])
                ->whereHas('license', fn ($query) => $query->where('license_number', $licenseNumber))
                ->first();
            if ($driver) {
                return $driver;
            }
        }

        return null;
    }

    private function updateDriver(Driver $driver, array $data): void
    {
        $updateData = collect($this->extractDriverData($data))->except(['password'])->toArray();

        if ($this->shouldUpdatePassword($data['password'] ?? '')) {
            $updateData['password'] = $data['password'];
        }

        if (! $driver->phone_verified_at && ! empty($data['phone'])) {
            $updateData['phone_verified_at'] = now();
        }

        $driver->update($updateData);
    }

    private function createDriver(array $data): Driver
    {
        $data['password'] = ! empty($data['password']) ? $data['password'] : 'password123';
        $data['phone_verified_at'] = now();
        $data['must_change_password'] = true;

        return Driver::create($this->extractDriverData($data));
    }

    private function extractDriverData(array $data): array
    {
        return collect($data)->only([
            'name',
            'username',
            'email',
            'phone',
            'normalized_phone',
            'password',
            'status',
            'blocked',
            'phone_verified_at',
            'must_change_password',
        ])->toArray();
    }

    private function upsertDriverProfile(Driver $driver, array $data): void
    {
        $profilePayload = [
            'driver_id' => $driver->id,
            'preferred_locale' => $data['preferable_language'] ?? 'ar',
            'bio' => $data['bio'] ?? null,
            'date_of_birth' => $data['birthday'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'national_id' => $data['national_id'] ?? null,
            'home_area' => $data['home_area'] ?? null,
            'address' => $data['address'] ?? null,
            'address_latitude' => $data['address_latitude'] ?? null,
            'address_longitude' => $data['address_longitude'] ?? null,
            'parking_address' => $data['parking_address'] ?? null,
            'parking_latitude' => $data['parking_latitude'] ?? null,
            'parking_longitude' => $data['parking_longitude'] ?? null,
            'emergency_contact' => $data['emergency_contact'] ?? null,
            'alternate_number' => $data['alternate_number'] ?? null,
        ];

        DriverProfile::updateOrCreate(
            ['driver_id' => $driver->id],
            $profilePayload
        );
    }

    private function upsertDriverLicense(Driver $driver, array $data): void
    {
        $licensePayload = [
            'driver_id' => $driver->id,
            'license_number' => $data['license_number'] ?? null,
            'issue_date' => $data['issue_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'plate_type' => $data['plate_type'] ?? [],
            'issuing_authority' => $data['authority'] ?? null,
            'license_class' => $data['class'] ?? [],
            'is_valid' => true,
        ];

        DriverLicense::updateOrCreate(
            ['driver_id' => $driver->id],
            $licensePayload
        );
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
            Log::warning('Driver import row failed', [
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

        Log::info('Drivers import chunk processed', [
            'chunk_size' => $chunkSize,
            'stats' => $this->stats,
        ]);
    }
}
