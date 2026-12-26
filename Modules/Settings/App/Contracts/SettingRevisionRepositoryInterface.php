<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Settings\App\Models\SettingRevisionHead;

interface SettingRevisionRepositoryInterface
{
    public function head(string $group, ?int $tenantId): ?SettingRevisionHead;

    public function lock(string $group, ?int $tenantId): SettingRevisionHead;

    public function advance(SettingRevisionHead $head): void;

    public function history(SettingRevisionHead $head): Builder;
}
