<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Models\CoreConfig;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorDocument;

class ModelRegistry
{
    /**
     * @var array<string, class-string>
     */
    private static array $modelClassMap = [
        'Admin' => Admin::class,
        'User' => User::class,
        'Tenant' => Tenant::class,
        'TenantAdmin' => TenantAdmin::class,
        'Vendor' => Vendor::class,
        'VendorDocument' => VendorDocument::class,
        'SupportTicket' => SupportTicket::class,
        'CoreConfig' => CoreConfig::class,
    ];

    public static function getFileDirectory(string $modelName): ?string
    {
        if (! isset(self::$modelClassMap[$modelName])) {
            return null;
        }

        $modelClass = self::$modelClassMap[$modelName];

        if (! class_exists($modelClass) || ! defined("{$modelClass}::".PresignedUploadConstants::FILES_DIRECTORY_CONSTANT)) {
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
        return array_values(array_filter(
            array_keys(self::$modelClassMap),
            static fn (string $modelName): bool => self::isSupported($modelName)
        ));
    }

    /**
     * @param  array<int, string>  $allowedModels
     * @return array<int, string>
     */
    public static function getSupportedModelsForSurface(array $allowedModels): array
    {
        return array_values(array_intersect(self::getSupportedModels(), $allowedModels));
    }

    /**
     * @return array<int, string>
     */
    public static function getAllowedMimeTypes(?string $modelName): array
    {
        if ($modelName === 'CmsPageMedia') {
            return array_values(array_diff(PresignedUploadConstants::ALLOWED_IMAGE_MIME_TYPES, ['image/svg+xml']));
        }

        return PresignedUploadConstants::ALLOWED_IMAGE_MIME_TYPES;
    }

    public static function register(string $modelName, string $modelClass): void
    {
        self::$modelClassMap[$modelName] = $modelClass;
    }
}
