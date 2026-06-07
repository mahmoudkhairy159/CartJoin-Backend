<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Imports\Concerns;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\Importable;
use Modules\Driver\App\Models\Driver;
use Modules\Vehicle\App\Enums\FuelTypeEnum;
use Modules\Vehicle\App\Enums\GearBoxEnum;
use Modules\Vehicle\App\Enums\VehicleBodyTypeEnum;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;
use Modules\Vehicle\App\Models\Vehicle;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ProcessesVehicleImportRows
{
    use Importable;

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

        $existing = Vehicle::where('plate_number', $data['plate_number'])->first();
        if ($existing && ! $this->override) {
            $this->stats['skipped']++;
            $this->stats['skipped_duplicated']++;

            return;
        }

        if ($this->isDryRun()) {
            if ($existing) {
                $this->stats['updated']++;
            } else {
                $this->stats['created']++;
            }

            return;
        }

        DB::transaction(fn () => $this->upsertVehicle($data));
    }

    private function getRowValue(Collection $row, string $key, mixed $default = ''): mixed
    {
        $alt = str_replace('_', '-', $key);

        return $row->get($key) ?? $row->get($alt) ?? $default;
    }

    private function isEmptyRow(Collection $row): bool
    {
        $plate = $this->trim($this->getRowValue($row, 'plate_number'));
        $brandId = $this->getRowValue($row, 'vehicle_brand_id');

        return $plate === '' && (string) $brandId === '';
    }

    private function trim(mixed $value): string
    {
        return trim((string) $value);
    }

    private function parseInt(mixed $value): ?int
    {
        $v = trim((string) $value);

        return $v === '' ? null : (is_numeric($v) ? (int) $v : null);
    }

    private function parseDate(mixed $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (is_numeric($v)) {
            try {
                $date = ExcelDate::excelToDateTimeObject((float) $v);

                return $date ? $date->format('Y-m-d') : null;
            } catch (\Throwable) {
                return null;
            }
        }
        try {
            $date = new \DateTimeImmutable($v);

            return $date->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseEnum(mixed $value, array $allowed): ?int
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        $int = is_numeric($v) ? (int) $v : null;

        return $int !== null && in_array($int, $allowed, true) ? $int : null;
    }

    /**
     * Parse special_options from row.
     * Supported formats:
     * - CSV IDs: "1,2,3"
     * - JSON array: [1,2,3]
     * - Single ID: "5"
     */
    private function parseSpecialOptions(mixed $value): array
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return [];
        }

        if (str_starts_with($raw, '[') && str_ends_with($raw, ']')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_values(array_unique(array_filter(array_map(
                    static fn ($item) => is_numeric($item) ? (int) $item : null,
                    $decoded
                ))));
            }
        }

        $parts = array_map('trim', explode(',', $raw));

        return array_values(array_unique(array_filter(array_map(
            static fn ($item) => is_numeric($item) ? (int) $item : null,
            $parts
        ))));
    }

    private function normalizeRowData(Collection $row): array
    {
        $specialOptionsRaw = $this->getRowValue($row, 'special_options', '');

        return [
            'vehicle_brand_id' => $this->parseInt($this->getRowValue($row, 'vehicle_brand_id')),
            'vehicle_model_id' => $this->parseInt($this->getRowValue($row, 'vehicle_model_id')),
            'vehicle_model_type_id' => $this->parseInt($this->getRowValue($row, 'vehicle_model_type_id')),
            'country_id' => $this->parseInt($this->getRowValue($row, 'country_id')),
            'year' => $this->parseInt($this->getRowValue($row, 'year')),
            'capacity' => $this->parseInt($this->getRowValue($row, 'capacity')),
            'driver_id' => $this->parseInt($this->getRowValue($row, 'driver_id')),
            'status' => $this->parseEnum($this->getRowValue($row, 'status', '1'), VehicleStatusEnum::values()),
            'is_owned' => $this->parseInt($this->getRowValue($row, 'is_owned', '1')) ?? 1,
            'gearbox' => $this->parseEnum($this->getRowValue($row, 'gearbox'), GearBoxEnum::values()),
            'fuel_type' => $this->parseEnum($this->getRowValue($row, 'fuel_type'), FuelTypeEnum::values()),
            'body_type' => $this->parseEnum($this->getRowValue($row, 'body_type'), VehicleBodyTypeEnum::values()),
            'current_mileage' => $this->parseInt($this->getRowValue($row, 'current_mileage')),
            'plate_number' => $this->trim($this->getRowValue($row, 'plate_number')),
            'insurance_expiry' => $this->parseDate($this->getRowValue($row, 'insurance_expiry')),
            'registration_expiry' => $this->parseDate($this->getRowValue($row, 'registration_expiry')),
            'special_options' => $this->parseSpecialOptions($specialOptionsRaw),
        ];
    }

    private function validateRow(array $data, int $index): bool
    {
        $vehicleId = Vehicle::where('plate_number', $data['plate_number'])->value('id');

        $rules = [
            'vehicle_brand_id' => ['nullable', 'integer', 'exists:vehicle_brands,id'],
            'vehicle_model_id' => ['required', 'integer', 'exists:vehicle_models,id'],
            'vehicle_model_type_id' => ['required', 'integer', 'exists:vehicle_model_types,id'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'year' => ['required', 'integer', 'min:1990', 'max:'.(date('Y') + 1)],
            'capacity' => ['required', 'integer', 'min:1'],
            'driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'status' => ['required', 'integer', Rule::in(VehicleStatusEnum::values())],
            'is_owned' => ['nullable', 'integer', 'in:0,1'],
            'gearbox' => ['required', 'integer', Rule::in(GearBoxEnum::values())],
            'fuel_type' => ['required', 'integer', Rule::in(FuelTypeEnum::values())],
            'body_type' => ['required', 'integer', Rule::in(VehicleBodyTypeEnum::values())],
            'current_mileage' => ['required', 'integer', 'min:0'],
            'plate_number' => ['required', 'string', 'max:255', Rule::unique('vehicles', 'plate_number')->ignore($vehicleId)],
            'insurance_expiry' => ['required', 'date', 'after:today'],
            'registration_expiry' => ['required', 'date', 'after:today'],
            'special_options' => ['nullable', 'array'],
            'special_options.*' => ['integer', 'exists:special_options,id'],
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

        return true;
    }

    /**
     * If driver_id is set but the driver does not exist, set to null so the row still imports.
     */
    private function sanitizeDriverId(array $data): array
    {
        if ($data['driver_id'] === null) {
            return $data;
        }
        $exists = Driver::where('id', $data['driver_id'])->exists();
        if (! $exists) {
            $data['driver_id'] = null;
        }

        return $data;
    }

    private function upsertVehicle(array $data): void
    {
        $existing = Vehicle::where('plate_number', $data['plate_number'])->first();

        $payload = [
            'vehicle_brand_id' => $data['vehicle_brand_id'],
            'vehicle_model_id' => $data['vehicle_model_id'],
            'vehicle_model_type_id' => $data['vehicle_model_type_id'],
            'country_id' => $data['country_id'],
            'year' => $data['year'],
            'capacity' => $data['capacity'],
            'driver_id' => $data['driver_id'],
            'status' => $data['status'],
            'is_owned' => $data['is_owned'] ?? 1,
            'gearbox' => $data['gearbox'],
            'fuel_type' => $data['fuel_type'],
            'body_type' => $data['body_type'],
            'current_mileage' => $data['current_mileage'],
            'plate_number' => $data['plate_number'],
            'insurance_expiry' => $data['insurance_expiry'],
            'registration_expiry' => $data['registration_expiry'],
            'special_options' => ! empty($data['special_options']) ? $data['special_options'] : null,
        ];

        if ($this->createdBy !== null) {
            if ($existing) {
                $payload['updated_by'] = $this->createdBy;
            } else {
                $payload['created_by'] = $this->createdBy;
            }
        }

        if ($existing) {
            $existing->update($payload);
            $existing->specialOptions()->sync($data['special_options'] ?? []);
            $this->stats['updated']++;

            return;
        }

        $vehicle = Vehicle::create($payload);
        $vehicle->specialOptions()->sync($data['special_options'] ?? []);
        $this->stats['created']++;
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
            Log::warning('Vehicle import row failed', [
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

        Log::info('Vehicles import chunk processed', [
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
