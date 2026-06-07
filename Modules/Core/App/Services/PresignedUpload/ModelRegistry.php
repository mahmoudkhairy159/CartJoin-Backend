<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Models\SupportTicket;
use Modules\Driver\App\Models\Driver;
use Modules\Driver\App\Models\DriverLicense;
use Modules\HR\App\Models\LeaveRequest;
use Modules\HR\App\Models\Payslip;
use Modules\HR\App\Models\ResignationRequest;
use Modules\Maintenance\App\Models\Emergency;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceRoute;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\TenantOwner;
use Modules\User\App\Models\User;
use Modules\Vehicle\App\Models\SpecialOption;
use Modules\Vehicle\App\Models\Vehicle;
use Modules\Vehicle\App\Models\VehicleBrand;
use Modules\Vehicle\App\Models\VehicleModel;

class ModelRegistry
{
    /**
     * @var array<string, class-string>
     */
    private static array $modelClassMap = [
        'Admin' => Admin::class,
        'User' => User::class,
        'Driver' => Driver::class,
        'DriverLicense' => DriverLicense::class,
        'Tenant' => Tenant::class,
        'TenantAdmin' => TenantAdmin::class,
        'TenantOwner' => TenantOwner::class,
        'Vehicle' => Vehicle::class,
        'VehicleModel' => VehicleModel::class,
        'VehicleBrand' => VehicleBrand::class,
        'SpecialOption' => SpecialOption::class,
        'SupportTicket' => SupportTicket::class,
        'CoreConfig' => CoreConfig::class,
        'Emergency' => Emergency::class,
        'MaintenanceRoute' => MaintenanceRoute::class,
        'ServiceRoute' => ServiceRoute::class,
        'LeaveRequest' => LeaveRequest::class,
        'ResignationRequest' => ResignationRequest::class,
        'Payslip' => Payslip::class,
    ];

    public static function getFileDirectory(string $modelName): ?string
    {
        if (! isset(self::$modelClassMap[$modelName])) {
            return null;
        }

        $modelClass = self::$modelClassMap[$modelName];

        if (! defined("{$modelClass}::".PresignedUploadConstants::FILES_DIRECTORY_CONSTANT)) {
            return null;
        }

        return constant("{$modelClass}::".PresignedUploadConstants::FILES_DIRECTORY_CONSTANT);
    }

    public static function isSupported(string $modelName): bool
    {
        return isset(self::$modelClassMap[$modelName]) && self::getFileDirectory($modelName) !== null;
    }

    /**
     * @return array<string>
     */
    public static function getSupportedModels(): array
    {
        return array_keys(self::$modelClassMap);
    }

    /**
     * @return array<int, string>
     */
    public static function getAllowedMimeTypes(?string $modelName): array
    {
        if ($modelName === 'Emergency') {
            return PresignedUploadConstants::ALLOWED_EMERGENCY_ATTACHMENT_MIME_TYPES;
        }

        return PresignedUploadConstants::ALLOWED_IMAGE_MIME_TYPES;
    }

    public static function register(string $modelName, string $modelClass): void
    {
        self::$modelClassMap[$modelName] = $modelClass;
    }
}
