<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Jobs\Concerns;

use BackedEnum;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Contracts\AdminRepositoryInterface;
use Modules\Admin\App\Models\Admin;
use RuntimeException;

trait ProcessesSpreadsheetRequests
{
    public function handle(): void
    {
        $lock = Cache::lock(static::class.':'.$this->publicId, $this->timeout + 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->generate();
        } finally {
            $lock->release();
        }
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private function claimSpreadsheet(string $model, BackedEnum $type, BackedEnum $processing): ?Model
    {
        return DB::transaction(function () use ($model, $type, $processing): ?Model {
            $job = $model::query()->where('public_id', $this->publicId)->where('type', $type)
                ->lockForUpdate()->first();

            if ($job === null || $job->status->isTerminal()) {
                return null;
            }

            $this->recordProgress($job, ['status' => $processing->value, 'started_at' => now()]);

            return $job;
        });
    }

    private function recordProgress(Model $job, array $changes): void
    {
        if (! $job->update($changes)) {
            throw new RuntimeException('Unable to persist spreadsheet progress.');
        }
    }

    private function requireAdminPermission(?int $requesterId, string $permission): void
    {
        $admin = $requesterId ? app(AdminRepositoryInterface::class)->getOneById($requesterId, ['role']) : null;
        if (! $admin instanceof Admin || ! $admin->is_active || $admin->blocked || ! $admin->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
