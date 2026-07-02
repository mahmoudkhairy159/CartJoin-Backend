<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Models\CoreConfig;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantOwner;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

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
        'TenantOwner' => TenantOwner::class,
        'SupportTicket' => SupportTicket::class,
        'CoreConfig' => CoreConfig::class,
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
        return PresignedUploadConstants::ALLOWED_IMAGE_MIME_TYPES;
    }

    public static function register(string $modelName, string $modelClass): void
    {
        self::$modelClassMap[$modelName] = $modelClass;
    }
}
