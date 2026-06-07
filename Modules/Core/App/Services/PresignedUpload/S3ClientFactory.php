<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Aws\S3\S3Client;

class S3ClientFactory
{
    private static ?S3Client $instance = null;

    public static function create(): S3Client
    {
        if (self::$instance === null) {
            $s3Config = config('filesystems.disks.s3');

            self::$instance = new S3Client([
                'version' => 'latest',
                'region' => $s3Config['region'],
                'credentials' => [
                    'key' => $s3Config['key'],
                    'secret' => $s3Config['secret'],
                ],
                'endpoint' => $s3Config['endpoint'] ?? null,
                'use_path_style_endpoint' => $s3Config['use_path_style_endpoint'] ?? false,
            ]);
        }

        return self::$instance;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
