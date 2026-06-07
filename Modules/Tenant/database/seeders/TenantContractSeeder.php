<?php

declare(strict_types=1);

namespace Modules\Tenant\database\seeders;

use Carbon\Carbon;
use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Enums\ContractTypeEnum;
use Modules\Tenant\App\Enums\ContractVehicleTypeSectionEnum;
use Modules\Tenant\App\Enums\PaymentTermsEnum;
use Modules\Tenant\App\Models\ContractAdditionalRequest;
use Modules\Tenant\App\Models\ContractVehicleType;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Vehicle\App\Models\VehicleModel;

class TenantContractSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::all();

        if ($tenants->isEmpty()) {
            $this->command->warn('No tenants found. Please run TenantSeeder first.');
            $this->seedStatistics('TenantContractSeeder', [
                'Status' => 'skipped — no tenants',
            ]);

            return;
        }

        $tenantsSkipped = 0;

        $vehicleModels = VehicleModel::where('status', 1)->get();

        if ($vehicleModels->isEmpty()) {
            $this->command->warn('No active vehicle models found. Please run VehicleSeeder first.');

            return;
        }

        $contractTemplates = $this->getContractTemplates();

        foreach ($tenants as $tenant) {
            $supervisors = Admin::inRandomOrder()->limit(rand(1, 3))->get();

            if ($supervisors->isEmpty()) {
                $this->command->warn("No supervisors found for tenant {$tenant->code}. Skipping.");
                $tenantsSkipped++;

                continue;
            }

            $branches = $tenant->tenantBranches()->pluck('id')->toArray();

            if (empty($branches)) {
                $this->command->warn("No branches found for tenant {$tenant->code}. Skipping.");
                $tenantsSkipped++;

                continue;
            }

            $seedAdminId = $supervisors->first()->id;

            foreach ($contractTemplates as $contractData) {
                $contract = TenantContract::create([
                    'tenant_id' => $tenant->id,
                    'created_by' => $seedAdminId,
                    'contract_type' => $contractData['contract_type'],
                    'number_of_routes' => $contractData['number_of_routes'] ?? null,
                    'payment_terms' => $contractData['payment_terms'],
                    'driver_stop_seconds' => $contractData['driver_stop_seconds'] ?? null,
                    'cancellation_minutes' => $contractData['cancellation_minutes'] ?? null,
                    'confirmation_hours' => $contractData['confirmation_hours'],
                    'allow_dynamic_requests' => $contractData['allow_dynamic_requests'],
                    'allow_unlimited_dynamic_requests' => $contractData['allow_unlimited_dynamic_requests'] ?? 0,
                    'dynamic_requests_count' => $contractData['dynamic_requests_count'] ?? 0,
                    'dynamic_driver_stop_seconds' => $contractData['dynamic_driver_stop_seconds'] ?? 0,
                    'allow_unlimited_dynamic_driver_stop_seconds' => $contractData['allow_unlimited_dynamic_driver_stop_seconds'] ?? 0,
                    'dynamic_cancellation_minutes' => $contractData['dynamic_cancellation_minutes'] ?? 0,
                    'allow_cancel_of_dynamic_requests' => $contractData['allow_cancel_of_dynamic_requests'] ?? 0,
                    'allow_additional_requests' => $contractData['allow_additional_requests'],
                    'allow_unlimited_additional_requests' => $contractData['allow_unlimited_additional_requests'] ?? 0,
                    'additional_requests_count' => $contractData['additional_requests_count'] ?? 0,
                    'additional_driver_stop_seconds' => $contractData['additional_driver_stop_seconds'] ?? 0,
                    'allow_unlimited_additional_driver_stop_seconds' => $contractData['allow_unlimited_additional_driver_stop_seconds'] ?? 0,
                    'additional_cancellation_minutes' => $contractData['additional_cancellation_minutes'] ?? 0,
                    'allow_cancel_of_additional_requests' => $contractData['allow_cancel_of_additional_requests'] ?? 0,
                    'start_date' => $contractData['start_date'],
                    'end_date' => $contractData['end_date'],
                ]);

                $contract->supervisors()->sync($supervisors->pluck('id')->toArray());
                $contract->branches()->sync($branches);

                $this->seedContractVehicleTypes($contract, $contractData, $vehicleModels);

                if (isset($contractData['additional_requests'])) {
                    foreach ($contractData['additional_requests'] as $additionalRequestData) {
                        $additionalRequest = ContractAdditionalRequest::create([
                            'tenant_contract_id' => $contract->id,
                            'created_by' => $seedAdminId,
                            'updated_by' => $seedAdminId,
                            'pickup_latitude' => $additionalRequestData['pickup_latitude'] ?? null,
                            'pickup_longitude' => $additionalRequestData['pickup_longitude'] ?? null,
                            'pickup_address' => $additionalRequestData['pickup_address'] ?? null,
                            'destination_latitude' => $additionalRequestData['destination_latitude'] ?? null,
                            'destination_longitude' => $additionalRequestData['destination_longitude'] ?? null,
                            'destination_address' => $additionalRequestData['destination_address'] ?? null,
                            'allowed_km' => $additionalRequestData['allowed_km'],
                            'allowed_hours' => $additionalRequestData['allowed_hours'],
                            'extra_km_price' => $additionalRequestData['extra_km_price'],
                            'extra_hour_price' => $additionalRequestData['extra_hour_price'],
                            'fixed_price' => $additionalRequestData['fixed_price'],
                        ]);

                        $additionalRequest->translateOrNew('en')->name = $additionalRequestData['name']['en'];
                        $additionalRequest->translateOrNew('en')->pickup_name = $additionalRequestData['pickup_name']['en'] ?? null;
                        $additionalRequest->translateOrNew('en')->destination_name = $additionalRequestData['destination_name']['en'] ?? null;

                        $additionalRequest->translateOrNew('ar')->name = $additionalRequestData['name']['ar'];
                        $additionalRequest->translateOrNew('ar')->pickup_name = $additionalRequestData['pickup_name']['ar'] ?? null;
                        $additionalRequest->translateOrNew('ar')->destination_name = $additionalRequestData['destination_name']['ar'] ?? null;

                        $additionalRequest->save();
                    }
                }

                $typeName = ContractTypeEnum::from($contractData['contract_type'])->name;
                $this->command->info("Created {$typeName} contract for tenant {$tenant->code}");
            }
        }

        $templatesCount = count($this->getContractTemplates());

        $this->seedStatistics('TenantContractSeeder', [
            'Tenants processed' => $tenants->count(),
            'Tenants skipped (no supervisor/branches)' => $tenantsSkipped,
            'Contract templates per tenant' => $templatesCount,
            'Rows in tenant_contracts' => TenantContract::count(),
            'Rows in contract_vehicle_types' => ContractVehicleType::count(),
            'Rows in contract_additional_requests' => ContractAdditionalRequest::count(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $contractData
     * @param  EloquentCollection<int, VehicleModel>  $vehicleModels
     */
    private function seedContractVehicleTypes(
        TenantContract $contract,
        array $contractData,
        EloquentCollection $vehicleModels,
    ): void {
        $sectionKeys = [
            'transportation_vehicle_types' => ContractVehicleTypeSectionEnum::TRANSPORTATION,
            'special_vehicle_types' => ContractVehicleTypeSectionEnum::SPECIAL,
            'dynamic_vehicle_types' => ContractVehicleTypeSectionEnum::DYNAMIC,
        ];

        $orderedModels = $vehicleModels->shuffle()->values();
        $modelCount = $orderedModels->count();
        $cursor = 0;

        foreach ($sectionKeys as $templateKey => $section) {
            if (! isset($contractData[$templateKey]) || ! is_array($contractData[$templateKey])) {
                continue;
            }

            foreach ($contractData[$templateKey] as $row) {
                $vehicleModel = $orderedModels[$cursor % $modelCount];
                $cursor++;

                ContractVehicleType::create([
                    'tenant_contract_id' => $contract->id,
                    'section' => $section->value,
                    'vehicle_model_id' => $vehicleModel->id,
                    'year_from' => $row['year_from'] ?? null,
                    'year_to' => $row['year_to'] ?? null,
                    'capacity' => $row['capacity'] ?? 0,
                ]);
            }
        }
    }

    /**
     * @return array{start_date: string, end_date: string}
     */
    private function seederContractDateRange(): array
    {
        $today = Carbon::today('UTC');

        return [
            'start_date' => $today->copy()->startOfYear()->toDateString(),
            'end_date' => $today->copy()->endOfYear()->addYear()->toDateString(),
        ];
    }

    private function seederVehicleYearTo(): int
    {
        return (int) Carbon::today('UTC')->format('Y');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getContractTemplates(): array
    {
        $dates = $this->seederContractDateRange();
        $vehicleYearTo = $this->seederVehicleYearTo();

        return [
            [
                'contract_type' => ContractTypeEnum::FIXED_ROUTE->value,
                'number_of_routes' => 10,
                'payment_terms' => PaymentTermsEnum::MONTHLY->value,
                'driver_stop_seconds' => 180,
                'cancellation_minutes' => 30,
                'confirmation_hours' => 6,
                'allow_dynamic_requests' => 0,
                'allow_unlimited_dynamic_requests' => 0,
                'dynamic_requests_count' => 0,
                'dynamic_driver_stop_seconds' => 0,
                'allow_unlimited_dynamic_driver_stop_seconds' => 0,
                'dynamic_cancellation_minutes' => 0,
                'allow_cancel_of_dynamic_requests' => 0,
                'allow_additional_requests' => 0,
                'allow_unlimited_additional_requests' => 0,
                'additional_requests_count' => 0,
                'additional_driver_stop_seconds' => 0,
                'allow_unlimited_additional_driver_stop_seconds' => 0,
                'additional_cancellation_minutes' => 0,
                'allow_cancel_of_additional_requests' => 0,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'transportation_vehicle_types' => [
                    ['year_from' => 2020, 'year_to' => $vehicleYearTo, 'capacity' => 4],
                    ['year_from' => 2019, 'year_to' => $vehicleYearTo, 'capacity' => 7],
                ],
            ],

            [
                'contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
                'number_of_routes' => 8,
                'payment_terms' => PaymentTermsEnum::QUARTERLY->value,
                'driver_stop_seconds' => 120,
                'cancellation_minutes' => 60,
                'confirmation_hours' => 12,
                'allow_dynamic_requests' => 0,
                'allow_unlimited_dynamic_requests' => 0,
                'dynamic_requests_count' => 0,
                'dynamic_driver_stop_seconds' => 0,
                'allow_unlimited_dynamic_driver_stop_seconds' => 0,
                'dynamic_cancellation_minutes' => 0,
                'allow_cancel_of_dynamic_requests' => 0,
                'allow_additional_requests' => 1,
                'allow_unlimited_additional_requests' => 0,
                'additional_requests_count' => 5,
                'additional_driver_stop_seconds' => 120,
                'allow_unlimited_additional_driver_stop_seconds' => 0,
                'additional_cancellation_minutes' => 30,
                'allow_cancel_of_additional_requests' => 1,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'transportation_vehicle_types' => [
                    ['year_from' => 2018, 'year_to' => $vehicleYearTo, 'capacity' => 5],
                ],
                'special_vehicle_types' => [
                    ['year_from' => 2018, 'year_to' => $vehicleYearTo, 'capacity' => 4],
                ],
                'additional_requests' => [
                    [
                        'pickup_latitude' => 30.0444,
                        'pickup_longitude' => 31.2357,
                        'pickup_address' => 'Tahrir Square, Downtown Cairo',
                        'destination_latitude' => 30.1125,
                        'destination_longitude' => 31.3994,
                        'destination_address' => 'Cairo International Airport, Heliopolis',
                        'allowed_km' => 40,
                        'allowed_hours' => 2,
                        'extra_km_price' => 15.00,
                        'extra_hour_price' => 50.00,
                        'fixed_price' => 250.00,
                        'name' => [
                            'en' => 'Airport Transfer Service',
                            'ar' => 'خدمة نقل المطار',
                        ],
                        'pickup_name' => [
                            'en' => 'Downtown Office',
                            'ar' => 'مكتب وسط البلد',
                        ],
                        'destination_name' => [
                            'en' => 'Cairo Airport',
                            'ar' => 'مطار القاهرة',
                        ],
                    ],
                ],
            ],

            [
                'contract_type' => ContractTypeEnum::DYNAMIC_ROUTE->value,
                'number_of_routes' => 0,
                'payment_terms' => PaymentTermsEnum::HALF_YEARLY->value,
                'driver_stop_seconds' => 0,
                'cancellation_minutes' => 0,
                'confirmation_hours' => 4,
                'allow_dynamic_requests' => 1,
                'allow_unlimited_dynamic_requests' => 0,
                'dynamic_requests_count' => 50,
                'dynamic_driver_stop_seconds' => 120,
                'allow_unlimited_dynamic_driver_stop_seconds' => 0,
                'dynamic_cancellation_minutes' => 15,
                'allow_cancel_of_dynamic_requests' => 1,
                'allow_additional_requests' => 1,
                'allow_unlimited_additional_requests' => 0,
                'additional_requests_count' => 10,
                'additional_driver_stop_seconds' => 90,
                'allow_unlimited_additional_driver_stop_seconds' => 0,
                'additional_cancellation_minutes' => 20,
                'allow_cancel_of_additional_requests' => 1,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'dynamic_vehicle_types' => [
                    ['year_from' => 2021, 'year_to' => $vehicleYearTo, 'capacity' => 4],
                ],
                'special_vehicle_types' => [
                    ['year_from' => 2020, 'year_to' => $vehicleYearTo, 'capacity' => 6],
                ],
                'additional_requests' => [
                    [
                        'pickup_latitude' => 30.0808,
                        'pickup_longitude' => 31.3200,
                        'pickup_address' => 'Heliopolis, Cairo',
                        'destination_latitude' => 30.0131,
                        'destination_longitude' => 31.6944,
                        'destination_address' => 'New Cairo, Fifth Settlement',
                        'allowed_km' => 25,
                        'allowed_hours' => 1.5,
                        'extra_km_price' => 12.00,
                        'extra_hour_price' => 40.00,
                        'fixed_price' => 180.00,
                        'name' => [
                            'en' => 'New Cairo Express',
                            'ar' => 'القاهرة الجديدة السريع',
                        ],
                        'pickup_name' => [
                            'en' => 'Heliopolis Center',
                            'ar' => 'وسط مصر الجديدة',
                        ],
                        'destination_name' => [
                            'en' => 'Fifth Settlement',
                            'ar' => 'التجمع الخامس',
                        ],
                    ],
                    [
                        'pickup_latitude' => 30.0131,
                        'pickup_longitude' => 31.2089,
                        'pickup_address' => 'Maadi, Cairo',
                        'destination_latitude' => 30.0760,
                        'destination_longitude' => 31.2900,
                        'destination_address' => 'Nasr City, Cairo',
                        'allowed_km' => 20,
                        'allowed_hours' => 1,
                        'extra_km_price' => 10.00,
                        'extra_hour_price' => 35.00,
                        'fixed_price' => 150.00,
                        'name' => [
                            'en' => 'City Connector',
                            'ar' => 'رابط المدينة',
                        ],
                        'pickup_name' => [
                            'en' => 'Maadi Metro Station',
                            'ar' => 'محطة مترو المعادي',
                        ],
                        'destination_name' => [
                            'en' => 'Nasr City Hub',
                            'ar' => 'مركز مدينة نصر',
                        ],
                    ],
                ],
            ],
        ];
    }
}
