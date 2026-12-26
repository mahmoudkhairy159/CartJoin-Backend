<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\SettingRevisionRepositoryInterface;
use Modules\Settings\App\Models\SettingRevisionHead;

final class SettingRevisionRepository extends CustomBaseRepository implements SettingRevisionRepositoryInterface
{
    public function model(): string
    {
        return SettingRevisionHead::class;
    }

    public function head(string $group, ?int $tenantId): ?SettingRevisionHead
    {
        return $this->heads($group, $tenantId)->first();
    }

    public function lock(string $group, ?int $tenantId): SettingRevisionHead
    {
        SettingRevisionHead::query()->insertOrIgnore(['scope_key' => $this->scope($group, $tenantId), 'tenant_id' => $tenantId, 'revision' => 0]);

        return $this->heads($group, $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function advance(SettingRevisionHead $head): void
    {
        if (! $head->exists || $head->increment('revision') !== 1) {
            throw new \RuntimeException('SettingRevisionHead write was rejected.');
        }
    }

    public function history(SettingRevisionHead $head): Builder
    {
        return AuditLog::query()->where('tenant_id', $head->tenant_id)
            ->where('subject_type', $head->getMorphClass())->where('subject_id', $head->id)
            ->where('event', 'settings.revised')->orderByDesc('id');
    }

    private function heads(string $group, ?int $tenantId): Builder
    {
        return SettingRevisionHead::query()->useWritePdo()->where('scope_key', $this->scope($group, $tenantId))
            ->where('tenant_id', $tenantId);
    }

    private function scope(string $group, ?int $tenantId): string
    {
        return $tenantId === null ? $group : $group.':'.$tenantId;
    }
}
