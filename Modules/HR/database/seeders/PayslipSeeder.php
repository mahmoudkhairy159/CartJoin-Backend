<?php

declare(strict_types=1);

namespace Modules\HR\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Faker\Factory as Faker;
use Modules\Driver\App\Models\Driver;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Models\Payslip;

class PayslipSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create('ar_EG'); // Arabic locale for Egyptian context
        $payslipModel = new Payslip();

        // Ensure we have drivers and admins before creating payslips
        $this->ensurePrerequisites();

        // Get all available drivers and admins
        $drivers = Driver::all();
        $admins = Admin::all();

        if ($drivers->isEmpty()) {
            $this->command->warn('No drivers found. Please run DriverSeeder first.');
            $this->seedStatistics('PayslipSeeder', [
                'Status' => 'skipped — no drivers',
            ]);

            return;
        }

        if ($admins->isEmpty()) {
            $this->command->warn('No admins found. Please run AdminSeeder first.');
            $this->seedStatistics('PayslipSeeder', [
                'Status' => 'skipped — no admins',
            ]);

            return;
        }

        // Create predefined payslips for development/testing
        $this->createPredefinedPayslips($drivers, $admins);

        // Create additional random payslips for comprehensive testing
        $this->createRandomPayslips($drivers, $admins, $faker);

        $this->seedStatistics('PayslipSeeder', [
            'Rows in payslips' => Payslip::count(),
        ]);
    }

    /**
     * Ensure prerequisites (drivers and admins) exist
     */
    private function ensurePrerequisites(): void
    {
        // Check if we need to run prerequisite seeders
        if (Driver::count() === 0) {
            $this->command->info('Running DriverSeeder...');
            $this->call(\Modules\Driver\database\seeders\DriverSeeder::class);
        }

        if (Admin::count() === 0) {
            $this->command->info('Running AdminSeeder...');
            $this->call(\Modules\Admin\Database\Seeders\AdminSeeder::class);
        }
    }

    /**
     * Create predefined payslips for development and testing
     */
    private function createPredefinedPayslips(\Illuminate\Database\Eloquent\Collection $drivers, \Illuminate\Database\Eloquent\Collection $admins): void
    {
        $this->command->info('Creating predefined payslips...');

        $predefinedPayslips = [
            // Current year payslips for key drivers
            [
                'driver_id' => $drivers->where('username', 'mahmoud.khairy')->first()?->id,
                'pay_year' => (int) date('Y'),
                'pay_month' => (int) date('n') - 1, // Previous month
                'created_by_id' => $admins->first()?->id,
                'created_by_type' => Admin::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            [
                'driver_id' => $drivers->where('username', 'yousef.khalil')->first()?->id,
                'pay_year' => (int) date('Y'),
                'pay_month' => (int) date('n') - 1,
                'created_by_id' => $admins->first()?->id,
                'created_by_type' => Admin::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            [
                'driver_id' => $drivers->where('username', 'ahmed.nouby')->first()?->id,
                'pay_year' => (int) date('Y'),
                'pay_month' => (int) date('n') - 2, // Two months ago
                'created_by_id' => $admins->first()?->id,
                'created_by_type' => Admin::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            // Last year payslips for historical data
            [
                'driver_id' => $drivers->where('username', 'mahmoud.khairy')->first()?->id,
                'pay_year' => (int) date('Y') - 1,
                'pay_month' => 12, // December
                'attachment' => 'payslip_mahmoud_khairy_' . ((int) date('Y') - 1) . '_12.pdf',
                'attachment_type' => AttachmentTypeEnum::PDF->value,
                'created_by_id' => $admins->first()?->id,
                'created_by_type' => Admin::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            [
                'driver_id' => $drivers->where('username', 'yousef.khalil')->first()?->id,
                'pay_year' => (int) date('Y') - 1,
                'pay_month' => 11, // November
                'created_by_id' => $admins->first()?->id,
                'created_by_type' => Admin::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
        ];

        $createdCount = 0;
        foreach ($predefinedPayslips as $payslipData) {
            // Skip if driver doesn't exist
            if (!$payslipData['driver_id']) {
                continue;
            }

            // Check if payslip already exists (unique constraint)
            $exists = Payslip::where('driver_id', $payslipData['driver_id'])
                ->where('pay_year', $payslipData['pay_year'])
                ->where('pay_month', $payslipData['pay_month'])
                ->exists();

            if (!$exists) {
                Payslip::create($payslipData);
                $createdCount++;
            }
        }

        $this->command->info("Created {$createdCount} predefined payslips.");
    }

    /**
     * Create additional random payslips for comprehensive testing
     */
    private function createRandomPayslips(\Illuminate\Database\Eloquent\Collection $drivers, \Illuminate\Database\Eloquent\Collection $admins, \Faker\Generator $faker): void
    {
        $this->command->info('Creating random payslips...');

        $randomPayslipsCount = 50; // Adjust based on needs
        $createdCount = 0;
        $attempts = 0;
        $maxAttempts = $randomPayslipsCount * 3; // Prevent infinite loops

        while ($createdCount < $randomPayslipsCount && $attempts < $maxAttempts) {
            $attempts++;

            $driver = $drivers->random();
            $admin = $admins->random();

            // Generate random year (current year - 2 to current year)
            $year = $faker->numberBetween((int) date('Y') - 2, (int) date('Y'));
            $month = $faker->numberBetween(1, 12);

            // Skip future months for current year
            if ($year === (int) date('Y') && $month > (int) date('n')) {
                continue;
            }

            // Check if payslip already exists (unique constraint)
            $exists =Payslip::where('driver_id', $driver->id)
                ->where('pay_year', $year)
                ->where('pay_month', $month)
                ->exists();

            if (!$exists) {
                $attachmentType = $faker->randomElement(AttachmentTypeEnum::getValues());
                $extension = $attachmentType === AttachmentTypeEnum::PDF->value ? 'pdf' : 'jpg';

                $payslipData = [
                    'driver_id' => $driver->id,
                    'pay_year' => $year,
                    'pay_month' => $month,
                    'created_by_id' => $admin->id,
                    'created_by_type' => Admin::class,
                    'updated_by_id' => $admin->id,
                    'updated_by_type' => Admin::class,
                ];

                Payslip::create($payslipData);
                $createdCount++;
            }
        }

        $this->command->info("Created {$createdCount} random payslips.");
    }




}
