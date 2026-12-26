<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Settings\App\Models\PlatformSetting;

interface PlatformSettingRepositoryInterface
{
    public function allKeyed(): Collection;

    public function findByKey(string $key): ?PlatformSetting;

    public function upsertKey(string $key, mixed $value): PlatformSetting;
}
