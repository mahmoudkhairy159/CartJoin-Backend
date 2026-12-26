<?php

declare(strict_types=1);

namespace Modules\Auth\App\Repositories\Concerns;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Modules\Auth\App\Support\OtpHash;

/** @template TCode of Model */
trait StoresStaffResetCodes
{
    /** @return TCode */
    private function storeCode(array $owner, #[\SensitiveParameter] string $code, Carbon $expiresAt): Model
    {
        $record = $this->model->newQuery()->create($owner + [
            'otp' => OtpHash::make($code),
            'expires_at' => $expiresAt,
        ]);
        if (! $record->exists) {
            throw new \RuntimeException('Reset code was not saved.');
        }

        return $record;
    }

    /** @return TCode|null */
    private function latestCode(array $owner): ?Model
    {
        $now = now();
        $codes = $this->model->newQuery()->where($owner);
        (clone $codes)->where('expires_at', '<=', $now)->delete();

        return $codes->where('expires_at', '>', $now)->latest('id')->first();
    }

    /** @param TCode $record */
    private function recordFailedAttempt(Model $record): void
    {
        // A new Eloquent instance forwards increment to an unfiltered query.
        if (! $record->exists || $record->getKey() === null || $record->increment('attempts') !== 1) {
            throw new \RuntimeException('Reset code attempt was not saved.');
        }
    }
}
