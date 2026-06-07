<?php

declare(strict_types=1);

namespace Modules\HR\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Carbon\Carbon;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Modules\Driver\App\Models\Driver;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Enums\ResignationRequestTypeEnum;
use Modules\HR\App\Models\ResignationRequest;

class ResignationRequestSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create('ar_EG'); // Arabic locale for Egyptian context
        $resignationRequestModel = new ResignationRequest();

        // Ensure we have drivers and admins before creating resignation requests
        $this->ensurePrerequisites();

        // Get all available drivers and admins
        $drivers = Driver::all();
        $admins = Admin::all();

        if ($drivers->isEmpty()) {
            $this->command->warn('No drivers found. Please run DriverSeeder first.');
            $this->seedStatistics('ResignationRequestSeeder', [
                'Status' => 'skipped — no drivers',
            ]);

            return;
        }

        if ($admins->isEmpty()) {
            $this->command->warn('No admins found. Please run AdminSeeder first.');
            $this->seedStatistics('ResignationRequestSeeder', [
                'Status' => 'skipped — no admins',
            ]);

            return;
        }

        // Create predefined resignation requests for development/testing
        $this->createPredefinedResignationRequests($drivers, $admins);

        // Create additional random resignation requests for comprehensive testing
        $this->createRandomResignationRequests($drivers, $admins, $faker);

        $this->seedStatistics('ResignationRequestSeeder', [
            'Rows in resignation_requests' => ResignationRequest::count(),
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
     * Create predefined resignation requests for development and testing
     */
    private function createPredefinedResignationRequests(\Illuminate\Database\Eloquent\Collection $drivers, \Illuminate\Database\Eloquent\Collection $admins): void
    {
        $this->command->info('Creating predefined resignation requests...');

        $predefinedRequests = [
            // Recent pending request
            [
                'driver_id' => $drivers->where('username', 'mahmoud.khairy')->first()?->id,
                'last_working_day' => $this->seedNow()->addDays(30),
                'reason' => 'أرغب في الاستقالة من العمل لأسباب شخصية. أشكركم على الفرصة التي منحتموها لي.',
                'resignation_type' => ResignationRequestTypeEnum::VOLUNTARY->value,
                'status' => ResignationRequestStatusEnum::PENDING->value,
                'created_by_id' => $drivers->where('username', 'mahmoud.khairy')->first()?->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $drivers->where('username', 'mahmoud.khairy')->first()?->id,
                'updated_by_type' => Driver::class,
            ],
            // Approved request
            [
                'driver_id' => $drivers->where('username', 'yousef.khalil')->first()?->id,
                'last_working_day' => $this->seedNow()->subDays(15),
                'reason' => 'تم قبول عرض عمل أفضل في شركة أخرى. أعتذر عن الإزعاج.',
                'resignation_type' => ResignationRequestTypeEnum::VOLUNTARY->value,
                'status' => ResignationRequestStatusEnum::APPROVED->value,
                'hr_comments' => 'تمت الموافقة على طلب الاستقالة. سيتم إجراء مقابلة خروج قريباً.',
                'reviewed_by' => $admins->first()?->id,
                'reviewed_at' => $this->seedNow()->subDays(10),
                'created_by_id' => $drivers->where('username', 'yousef.khalil')->first()?->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            // Rejected request
            [
                'driver_id' => $drivers->where('username', 'ahmed.nouby')->first()?->id,
                'last_working_day' => $this->seedNow()->addDays(60),
                'reason' => 'أرغب في ترك العمل بسبب ظروف صحية.',
                'resignation_type' => ResignationRequestTypeEnum::VOLUNTARY->value,
                'status' => ResignationRequestStatusEnum::REJECTED->value,
                'hr_comments' => 'تم رفض الطلب. يرجى مناقشة الأمر مع المدير المباشر.',
                'reviewed_by' => $admins->first()?->id,
                'reviewed_at' => $this->seedNow()->subDays(5),
                'created_by_id' => $drivers->where('username', 'ahmed.nouby')->first()?->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
            // Retirement request
            [
                'driver_id' => $drivers->where('username', 'mohamed.ali')->first()?->id,
                'last_working_day' => $this->seedNow()->addDays(90),
                'reason' => 'حان موعد التقاعد. أود أن أتقدم بطلب استقالة رسمي.',
                'resignation_type' => ResignationRequestTypeEnum::RETIREMENT->value,
                'status' => ResignationRequestStatusEnum::PENDING->value,
                'created_by_id' => $drivers->where('username', 'mohamed.ali')->first()?->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $drivers->where('username', 'mohamed.ali')->first()?->id,
                'updated_by_type' => Driver::class,
            ],
            // End of contract request
            [
                'driver_id' => $drivers->where('username', 'hassan.mahmoud')->first()?->id,
                'last_working_day' => $this->seedNow()->addDays(45),
                'reason' => 'انتهاء عقد العمل. لا أرغب في تجديد العقد.',
                'resignation_type' => ResignationRequestTypeEnum::END_OF_CONTRACT->value,
                'status' => ResignationRequestStatusEnum::APPROVED->value,
                'hr_comments' => 'تمت الموافقة على انتهاء العقد. سيتم إجراء الإجراءات اللازمة.',
                'reviewed_by' => $admins->first()?->id,
                'reviewed_at' => $this->seedNow()->subDays(3),
                'created_by_id' => $drivers->where('username', 'hassan.mahmoud')->first()?->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $admins->first()?->id,
                'updated_by_type' => Admin::class,
            ],
        ];

        $createdCount = 0;
        foreach ($predefinedRequests as $requestData) {
            // Skip if driver doesn't exist
            if (!$requestData['driver_id']) {
                continue;
            }

            // Check if resignation request already exists for this driver
            $exists = ResignationRequest::where('driver_id', $requestData['driver_id'])
                ->where('last_working_day', $requestData['last_working_day'])
                ->exists();

            if (!$exists) {
                ResignationRequest::create($requestData);
                $createdCount++;
            }
        }

        $this->command->info("Created {$createdCount} predefined resignation requests.");
    }

    /**
     * Create additional random resignation requests for comprehensive testing
     */
    private function createRandomResignationRequests(\Illuminate\Database\Eloquent\Collection $drivers, \Illuminate\Database\Eloquent\Collection $admins, \Faker\Generator $faker): void
    {
        $this->command->info('Creating random resignation requests...');

        $randomRequestsCount = 30; // Adjust based on needs
        $createdCount = 0;
        $attempts = 0;
        $maxAttempts = $randomRequestsCount * 3; // Prevent infinite loops

        while ($createdCount < $randomRequestsCount && $attempts < $maxAttempts) {
            $attempts++;

            $driver = $drivers->random();
            $admin = $admins->random();

            // Generate random resignation request data
            $resignationType = $faker->randomElement(ResignationRequestTypeEnum::getValues());
            $status = $faker->randomElement(ResignationRequestStatusEnum::getValues());

            // Generate last working day (between 1 month ago and 6 months from now)
            $lastWorkingDay = $faker->dateTimeBetween('-1 month', '+6 months');

            // Generate creation date (between 3 months ago and now)
            $createdAt = $faker->dateTimeBetween('-3 months', 'now');

            // Generate review date if status is approved or rejected
            $reviewedAt = null;
            $reviewedBy = null;
            $hrComments = null;

            if (in_array($status, [ResignationRequestStatusEnum::APPROVED->value, ResignationRequestStatusEnum::REJECTED->value])) {
                $reviewedAt = $faker->dateTimeBetween($createdAt, 'now');
                $reviewedBy = $admin->id;
                $hrComments = $this->generateHrComments($status, $faker);
            }

            // Generate reason based on resignation type
            $reason = $this->generateReason($resignationType, $faker);

           

            $requestData = [
                'driver_id' => $driver->id,
                'last_working_day' => $lastWorkingDay,
                'reason' => $reason,
                'resignation_type' => $resignationType,
                'status' => $status,
                'hr_comments' => $hrComments,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
                'created_by_id' => $driver->id,
                'created_by_type' => Driver::class,
                'updated_by_id' => $reviewedBy ? $admin->id : $driver->id,
                'updated_by_type' => $reviewedBy ? Admin::class : Driver::class,
                'created_at' => $createdAt,
                'updated_at' => $reviewedAt ?: $createdAt,
            ];

            ResignationRequest::create($requestData);
            $createdCount++;
        }

        $this->command->info("Created {$createdCount} random resignation requests.");
    }

    /**
     * Generate HR comments based on status
     */
    private function generateHrComments(int $status, \Faker\Generator $faker): string
    {
        $approvedComments = [
            'تمت الموافقة على طلب الاستقالة. سيتم إجراء مقابلة خروج قريباً.',
            'تم قبول طلب الاستقالة. نتمنى لك التوفيق في مسيرتك المهنية.',
            'تمت الموافقة. يرجى تسليم المهام والمعدات قبل آخر يوم عمل.',
            'تم قبول الطلب. سيتم إعداد المستندات اللازمة لإنهاء العقد.',
        ];

        $rejectedComments = [
            'تم رفض الطلب. يرجى مناقشة الأمر مع المدير المباشر.',
            'لا يمكن قبول الطلب في الوقت الحالي. يرجى إعادة النظر.',
            'تم رفض الطلب لأسباب إدارية. يرجى التواصل مع قسم الموارد البشرية.',
            'لا يمكن الموافقة على الطلب حالياً. يرجى المحاولة لاحقاً.',
        ];

        if ($status === ResignationRequestStatusEnum::APPROVED->value) {
            return $faker->randomElement($approvedComments);
        } else {
            return $faker->randomElement($rejectedComments);
        }
    }

    /**
     * Generate reason based on resignation type
     */
    private function generateReason(int $resignationType, \Faker\Generator $faker): string
    {
        $voluntaryReasons = [
            'أرغب في الاستقالة من العمل لأسباب شخصية. أشكركم على الفرصة التي منحتموها لي.',
            'تم قبول عرض عمل أفضل في شركة أخرى. أعتذر عن الإزعاج.',
            'أرغب في ترك العمل للتركيز على مشروع شخصي.',
            'أرغب في الاستقالة لأسباب عائلية.',
            'أرغب في تغيير مساري المهني.',
            'أرغب في الاستقالة لأسباب صحية.',
        ];

        $retirementReasons = [
            'حان موعد التقاعد. أود أن أتقدم بطلب استقالة رسمي.',
            'أرغب في التقاعد بعد سنوات من الخدمة المخلصة.',
            'حان موعد التقاعد حسب القانون. أود إنهاء خدمتي.',
            'أرغب في التقاعد للاستمتاع بوقتي مع العائلة.',
        ];

        $endOfContractReasons = [
            'انتهاء عقد العمل. لا أرغب في تجديد العقد.',
            'انتهت مدة العقد ولا أرغب في الاستمرار.',
            'انتهاء العقد المحدد. أود عدم تجديده.',
            'انتهت فترة العقد وأرغب في ترك العمل.',
        ];

        return match ($resignationType) {
            ResignationRequestTypeEnum::VOLUNTARY->value => $faker->randomElement($voluntaryReasons),
            ResignationRequestTypeEnum::RETIREMENT->value => $faker->randomElement($retirementReasons),
            ResignationRequestTypeEnum::END_OF_CONTRACT->value => $faker->randomElement($endOfContractReasons),
            default => $faker->randomElement($voluntaryReasons),
        };
    }
}
