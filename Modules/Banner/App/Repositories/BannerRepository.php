<?php

declare(strict_types=1);

namespace Modules\Banner\App\Repositories;

use App\Scopes\ActiveScope;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Banner\App\Contracts\BannerRepositoryInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Jobs\StoreBannerImageSourcesJob;
use Modules\Banner\App\Models\Banner;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Storefront\App\Contracts\StorefrontDesignRevisionInterface;
use RuntimeException;
use Throwable;

class BannerRepository extends CustomBaseRepository implements BannerRepositoryInterface
{
    private const MEDIA_FIELDS = ['image', 'mobile_image'];

    public function model(): string
    {
        return Banner::class;
    }

    public function createOne(array $data): Model|false
    {
        $draft = (bool) ($data['draft'] ?? false);
        unset($data['draft']);

        return $this->writeWithStagedUploads($data, (int) $data['tenant_id'], function (array $data) use ($draft): Model {
            $banner = $this->model->newInstance(array_filter($data, static fn ($value) => $value !== null));
            $banner->is_published = ! $draft;

            if (! $banner->save()) {
                throw new RuntimeException('Could not create banner.');
            }

            return $banner;
        });
    }

    public function updateOne(array $data, $id): bool
    {
        $draft = (bool) ($data['draft'] ?? false);
        unset($data['draft']);

        return $this->writeWithStagedUploads($data, $this->bannerTenantId((int) $id), function (array $data) use ($id, $draft): bool {
            $banner = $this->lockedBanner((int) $id);
            $previousPaths = $this->storedMediaPaths($banner);

            if ($draft && $banner->is_published && $banner->published_snapshot === null) {
                $banner->published_snapshot = $banner->publicationSnapshot();
            }

            $banner->fill($data);

            if ((array_key_exists('starts_at', $data) || array_key_exists('ends_at', $data))
                && $banner->starts_at !== null
                && $banner->ends_at?->lt($banner->starts_at)) {
                throw ValidationException::withMessages([
                    'ends_at' => __('validation.after_or_equal', ['attribute' => 'ends_at', 'date' => 'starts_at']),
                ]);
            }

            if (! $banner->save()) {
                throw new RuntimeException('Could not update banner.');
            }

            $this->deleteMediaAfterCommit(array_diff($previousPaths, $this->storedMediaPaths($banner)));

            return true;
        }, (int) $id);
    }

    public function deleteOne($id, bool $canPublish = true): bool
    {
        return $this->writeWithStagedUploads([], $this->bannerTenantId((int) $id), function () use ($id, $canPublish): bool {
            $banner = $this->lockedBanner((int) $id);
            $this->requirePublicationPermission($banner, $canPublish);
            $previousPaths = $this->storedMediaPaths($banner);

            if (! $banner->delete()) {
                throw new RuntimeException('Could not delete banner.');
            }

            $this->deleteMediaAfterCommit($previousPaths);

            return true;
        });
    }

    private function bannerTenantId(int $id): int
    {
        return (int) $this->applyTenantPredicate($this->model->newQuery())->findOrFail($id, ['tenant_id'])->tenant_id;
    }

    private function lockedBanner(int $id): Banner
    {
        return $this->applyTenantPredicate($this->model->newQuery())->lockForUpdate()->findOrFail($id);
    }

    private function writeWithStagedUploads(array $data, int $tenantId, Closure $persist, ?int $bannerId = null): Model|bool
    {
        $staged = [];

        try {
            foreach (self::MEDIA_FIELDS as $field) {
                $file = $data[$field] ?? null;
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $path = Banner::FILES_DIRECTORY.'/'.$file->hashName();
                $staged[] = $path;

                if (Storage::disk('s3')->putFileAs(Banner::FILES_DIRECTORY, $file, basename($path)) === false) {
                    throw new RuntimeException('Could not upload banner image.');
                }

                $data[$field] = $path;
            }

            // If a caller already owns a transaction, its rollback must also
            // compensate any uploads after this repository's savepoint commits.
            if ($staged !== [] && DB::transactionLevel() > 0) {
                $rollback = fn () => $this->deleteMultipleFiles(array_unique($staged));
                foreach (app('db.transactions')->callbackApplicableTransactions() as $transaction) {
                    if ($transaction->connection === DB::connection()->getName()) {
                        $transaction->addCallbackForRollback($rollback);
                    }
                }
            }

            return DB::transaction(function () use ($tenantId, $persist, $data, $staged, $bannerId): Model|bool {
                app(StorefrontDesignRevisionInterface::class)->advanceRevision($tenantId);
                $result = $persist($data);
                $id = $result instanceof Banner ? (int) $result->id : $bannerId;

                foreach ($staged as $path) {
                    if ($result !== false && $id !== null && ResponsiveImageService::mayBeRaster($path)) {
                        StoreBannerImageSourcesJob::dispatch($tenantId, $id, $path)->onQueue('maintenance')->afterCommit();
                    }
                }

                return $result;
            });
        } catch (Throwable $error) {
            $this->deleteMultipleFiles(array_unique($staged));

            if ($error instanceof AuthorizationException || $error instanceof ModelNotFoundException || $error instanceof ValidationException) {
                throw $error;
            }

            report($error);

            return false;
        }
    }

    private function storedMediaPaths(Banner $banner): array
    {
        return $banner->retainedImagePaths();
    }

    private function deleteMediaAfterCommit(array $paths): void
    {
        if ($paths !== []) {
            DB::afterCommit(fn () => $this->deleteMultipleFiles(array_unique($paths)));
        }
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a banner.
     */
    public function toggleIsActive(int $id, bool $canPublish = true): bool
    {
        return $this->writeWithStagedUploads([], $this->bannerTenantId($id), function () use ($id, $canPublish): bool {
            $banner = $this->lockedBanner($id);
            $this->requirePublicationPermission($banner, $canPublish);
            $active = ! $banner->publishedVersion()->is_active;
            $snapshot = $banner->published_snapshot;
            if ($snapshot !== null) {
                $snapshot['is_active'] = (int) $active;
                $banner->published_snapshot = $snapshot;
            }

            $banner->is_active = (int) $active;

            if (! $banner->save()) {
                throw new RuntimeException('Could not toggle banner.');
            }

            return true;
        });
    }

    private function requirePublicationPermission(Banner $banner, bool $canPublish): void
    {
        if ($banner->is_published && ! $canPublish) {
            throw new AuthorizationException(__('banner::app.banners.publish-permission-required'));
        }
    }

    private function pendingPublication(Builder $query): Builder
    {
        return $query->where(fn (Builder $banners): Builder => $banners
            ->where('is_published', 0)
            ->orWhereNotNull('published_snapshot'));
    }

    public function hasPendingPublication(int $tenantId): bool
    {
        return $this->pendingPublication($this->model->newQuery()->withoutGlobalScope(ActiveScope::class)->where('tenant_id', $tenantId))->exists();
    }

    public function previewBanners(int $tenantId): Collection
    {
        $now = now('UTC');

        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('is_active', 1)->with('translations')->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (Banner $banner): bool => $banner->hasUnpublishedChanges() || $banner->windowState($now) === 'live')
            ->values();
    }

    /** Called within the revision-checked Storefront Design publication transaction. */
    public function publishPending(int $tenantId, Closure $validate): void
    {
        $pending = $this->pendingPublication($this->model->newQuery()->withoutGlobalScope(ActiveScope::class)->where('tenant_id', $tenantId))
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($pending as $banner) {
            $validate($banner);
            $previousPaths = $this->storedMediaPaths($banner);
            $banner->is_published = true;
            $banner->published_snapshot = null;

            if (! $banner->save()) {
                throw new RuntimeException('Could not publish banner.');
            }

            $this->deleteMediaAfterCommit(array_diff($previousPaths, $this->storedMediaPaths($banner)));
        }
    }

    /**
     * Schedule-aware active banners for a tenant + placement, ordered for
     * storefront rendering.
     */
    public function getActiveForPlacement(int $tenantId, int $placementValue, ?int $bannerId = null, ?CarbonInterface $at = null): Collection
    {
        $now = $at ?? now('UTC');

        return $this->model
            ->newQuery()
            ->withoutGlobalScope(ActiveScope::class)
            ->where('tenant_id', $tenantId)
            ->when($bannerId !== null, fn (Builder $query): Builder => $query->whereKey($bannerId))
            ->where('is_published', 1)
            ->where(function (Builder $query) use ($placementValue, $now): void {
                $query->whereNotNull('published_snapshot')->orWhere(fn (Builder $live): Builder => $live
                    ->where('placement', $placementValue)
                    ->where('is_active', 1)
                    ->where(fn (Builder $window): Builder => $window->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(fn (Builder $window): Builder => $window->whereNull('ends_at')->orWhere('ends_at', '>=', $now)));
            })
            ->with('translations')->get()
            ->map(fn (Banner $banner): Banner => $banner->publishedVersion())
            ->filter(fn (Banner $banner): bool => $banner->placement->value === $placementValue && $banner->windowState($now) === 'live')
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
    }

    /** @param list<BannerPlacement> $placements */
    public function nextStartAt(int $tenantId, array $placements, CarbonInterface $at): ?CarbonInterface
    {
        return $this->model->newQuery()
            ->withoutGlobalScope(ActiveScope::class)
            ->where('tenant_id', $tenantId)->where('is_published', 1)
            ->where(fn (Builder $query): Builder => $query->whereNotNull('published_snapshot')
                ->orWhere(fn (Builder $scheduled): Builder => $scheduled
                    ->whereIn('placement', array_column($placements, 'value'))
                    ->where('is_active', 1)->where('starts_at', '>', $at)))
            ->get(['id', 'tenant_id', 'placement', 'is_active', 'starts_at', 'ends_at', 'published_snapshot'])
            ->map(fn (Banner $banner): Banner => $banner->publishedVersion())
            ->filter(fn (Banner $banner): bool => in_array($banner->placement, $placements, true)
                && $banner->windowState($at) === 'scheduled'
                && ($banner->ends_at === null || $banner->ends_at->gte($banner->starts_at)))
            ->min('starts_at');
    }
}
