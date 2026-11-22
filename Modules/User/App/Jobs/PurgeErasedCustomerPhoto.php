<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\User\App\Models\User;

final class PurgeErasedCustomerPhoto implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    public function handle(ResponsiveImageService $images): void
    {
        $user = User::withoutGlobalScopes()->whereNotNull('account_erased_at')->find($this->userId);
        $path = $user?->erasure_photo_path;
        if ($path === null) {
            return;
        }
        if (! preg_match('~^users/[A-Za-z0-9._-]+$~D', $path) || str_contains($path, '..')) {
            throw new \DomainException('Erased customer media requires manual review.');
        }
        if (! User::withoutGlobalScopes()->where('image', $path)->exists()) {
            if (ResponsiveImageService::mayBeRaster($path)) {
                $images->delete('s3', $path);
            } elseif (! Storage::disk('s3')->delete($path)) {
                throw new \RuntimeException('Could not remove erased customer media.');
            }
        }
        $user->forceFill(['erasure_photo_path' => null])->saveOrFail();
    }
}
