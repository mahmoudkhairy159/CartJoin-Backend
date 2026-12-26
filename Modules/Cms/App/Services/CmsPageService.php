<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cms\App\Contracts\CmsPageRepositoryInterface;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Jobs\DeleteCmsPageMediaObjectsJob;
use Modules\Cms\App\Jobs\GenerateCmsPageMediaVariantsJob;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageMedia;
use Modules\Cms\App\Models\CmsPageRevision;
use Modules\Cms\App\Support\CmsContent;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Cms\App\Support\CmsPublication;
use Modules\Cms\App\Traits\StampsTenantContext;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Models\UploadSession;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CmsPageService extends BaseService implements CmsPageServiceInterface
{
    use StampsTenantContext;

    public const DEFAULT_RELATIONS = ['translations', 'media', 'workingRevision'];

    private const PUBLIC_RELATIONS = ['translations', 'media'];

    public function __construct(
        protected CmsPageRepositoryInterface $cmsPageRepository,
        private readonly CmsPublication $publication,
        private readonly CmsContent $content,
        private readonly ContentBlockServiceInterface $contentBlocks,
        private readonly SeoServiceInterface $seoService,
        private readonly StorefrontDesignServiceInterface $storefrontDesign,
        private readonly ReferenceDataCache $referenceCache,
    ) {}

    protected function getRepository(): CmsPageRepositoryInterface
    {
        return $this->cmsPageRepository;
    }

    public function createOne(array $data): Model
    {
        $data = $this->stampTenantId($data);
        $data['status'] = CmsPageStatus::DRAFT->value;

        return DB::transaction(function () use ($data): CmsPage {
            $attributes = array_intersect_key($data, array_flip(['tenant_id', 'status', 'slug', 'sort_order', ...core()->getSupportedLanguagesKeys()]));
            foreach (core()->getSupportedLanguagesKeys() as $locale) {
                if (isset($attributes[$locale]['content'])) {
                    $attributes[$locale]['content'] = $this->content->html($attributes[$locale]['content'], httpsImages: true);
                }
            }

            $actor = $this->tenantActor();
            $page = $this->cmsPageRepository->createOne(array_filter($attributes, fn ($value) => $value !== null) + $this->actorAttributes('created_by', $actor));
            if (! $page instanceof CmsPage) {
                throw ValidationException::withMessages(['slug' => __('cms::app.cms-pages.slug-taken', ['slug' => $attributes['slug']])]);
            }

            $page->refresh();
            $snapshot = $this->currentSnapshot($page);
            $snapshot['blocks'] = $data['blocks'] ?? [];
            $this->validateBlocks($page, $snapshot['blocks']);
            $this->saveDraft($page, $snapshot, 'created', $actor);

            return $page->load(self::DEFAULT_RELATIONS);
        });
    }

    public function updateOne(array $data, int $id): bool
    {
        return DB::transaction(function () use ($data, $id): bool {
            $page = $this->lockPage($id, isset($data['revision']) ? (int) $data['revision'] : null);
            $snapshot = $this->currentSnapshot($page);
            $this->preserveBaseline($page, $snapshot);

            foreach (['slug', 'sort_order', 'blocks'] as $field) {
                if (array_key_exists($field, $data)) {
                    $snapshot[$field] = $data[$field];
                }
            }

            foreach (core()->getSupportedLanguagesKeys() as $locale) {
                if (! isset($data[$locale])) {
                    continue;
                }

                $translation = array_replace($snapshot['translations'][$locale] ?? [], $data[$locale]);
                if (! filled($translation['title'] ?? null)) {
                    throw ValidationException::withMessages([$locale.'.title' => __('validation.required', ['attribute' => $locale.'.title'])]);
                }

                $translation['slug'] ??= $this->newLocaleSlug($translation['title']);
                $translation['content'] = $this->content->html($translation['content'] ?? null, httpsImages: true);
                $snapshot['translations'][$locale] = $translation;
            }

            if (array_key_exists('blocks', $data)) {
                $this->validateBlocks($page, $snapshot['blocks']);
            }

            $this->saveDraft($page, $snapshot, 'draft_updated', $this->tenantActor());

            return true;
        }, attempts: 3);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $page = $this->lockPage($id);
            $this->publication->assertNotHeld($page);
            $tenantId = (int) $page->tenant_id;
            if ($page->isPubliclyVisible() || $page->published_at !== null || $page->published_revision !== null) {
                $wasPublic = $page->isPubliclyVisible();
                if ($wasPublic) {
                    $this->preserveBaseline($page, $this->currentSnapshot($page));
                }
                $page->fill($this->cancelledSchedule() + ['status' => CmsPageStatus::ARCHIVED->value]);
                $this->stampUpdatedBy($page, $this->tenantActor());
                $this->cmsPageRepository->persist($page);
                $this->publication->changed($page, 'page.retired', ['revision' => $page->revision]);
                if ($wasPublic) {
                    $this->refreshSitemap($tenantId);
                }

                return true;
            }

            $media = $page->media;
            $this->publication->changed($page, 'page.deleted', ['slug' => $page->slug, 'revision' => $page->revision]);

            if (! $page->delete()) {
                return false;
            }

            $prefix = CmsPageMedia::FILES_DIRECTORY.'/'.$tenantId.'/'.$id.'/';
            foreach ($media as $item) {
                $path = (string) $item->path;
                if (str_starts_with($path, $prefix)) {
                    $legacyVariants = array_filter($item->variants ?? [], fn (array $variant): bool => ! isset($variant['name']));
                    $paths = array_filter([$path, ...array_column($legacyVariants, 'path')], fn (string $storagePath): bool => str_starts_with($storagePath, $prefix));
                    DeleteCmsPageMediaObjectsJob::dispatch((string) $item->disk, $paths)->onQueue('maintenance')->afterCommit();
                }
            }

            return true;
        });
    }

    public function transitionStatus(int $id, CmsPageStatus $status, bool $force = false, ?int $revision = null): bool
    {
        if ($force && $status === CmsPageStatus::ARCHIVED) {
            return $this->moderateArchive($id);
        }

        return DB::transaction(function () use ($id, $status, $revision): bool {
            $page = $this->lockPage($id, $revision);
            $current = $page->status;
            if ($status !== CmsPageStatus::ARCHIVED) {
                $this->publication->assertNotHeld($page);
            }

            if ($current !== $status && ! $current->canTransitionTo($status)) {
                throw ValidationException::withMessages(['status' => __('cms::app.cms-pages.invalid-transition', [
                    'from' => $current->value,
                    'to' => $status->value,
                ])]);
            }

            if ($status === CmsPageStatus::PUBLISHED) {
                if ($current !== $status || $page->hasUnpublishedChanges()) {
                    $snapshot = $this->currentSnapshot($page);
                    $this->preserveBaseline($page, $snapshot);
                    $this->publishSnapshot($page, $snapshot, $this->tenantActor());
                }

                return true;
            }

            if ($current !== $status) {
                if ($current === CmsPageStatus::PUBLISHED) {
                    $this->preserveBaseline($page, $this->currentSnapshot($page));
                }
                $page->fill($this->cancelledSchedule() + ['status' => $status->value]);
                $this->stampUpdatedBy($page, $this->tenantActor());
                $this->cmsPageRepository->persist($page);
                $this->publication->changed($page, 'page.'.strtolower($status->name), ['from' => $current->value, 'to' => $status->value]);
                if ($current === CmsPageStatus::PUBLISHED) {
                    $this->refreshSitemap((int) $page->tenant_id);
                }
            }

            return true;
        }, attempts: 3);
    }

    public function moderateArchive(int $id, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($id, $reason): bool {
            $page = $this->lockPage($id);
            $this->cmsPageRepository->persist($page->fill($this->cancelledSchedule()));
            $this->publication->hold($page, $reason);
            $this->refreshSitemap((int) $page->tenant_id);

            return true;
        });
    }

    public function releaseModeration(int $id, ?string $reason = null): void
    {
        $page = $this->findOneById($id);
        $this->publication->release($page, $reason);
    }

    public function revisions(int $id): array
    {
        /** @var CmsPage $page */
        $page = $this->findOneById($id, self::DEFAULT_RELATIONS);
        $versions = $page->revisions()->latest('revision')->limit(100)->get();
        if ($versions->isEmpty()) {
            return [[
                'revision' => $page->revision,
                'created_at' => $page->updated_at?->toIso8601String(),
                'created_by_id' => $page->updated_by_id,
                'created_by_type' => $page->updated_by_type,
                'is_working' => true,
                'is_published' => $page->isPubliclyVisible(),
                'title' => $page->title,
            ]];
        }

        return $versions->map(fn (CmsPageRevision $revision): array => [
            'revision' => $revision->revision,
            'created_at' => $revision->created_at?->toIso8601String(),
            'created_by_id' => $revision->created_by_id,
            'created_by_type' => $revision->created_by_type,
            'is_working' => $revision->id === $page->draft_revision_id,
            'is_published' => $revision->revision === $page->published_revision && $page->isPubliclyVisible(),
            'title' => $revision->snapshot['translations'][app()->getLocale()]['title'] ?? $revision->snapshot['translations']['en']['title'] ?? null,
        ])->all();
    }

    public function restoreRevision(int $id, int $version, ?int $expected): CmsPage
    {
        return DB::transaction(function () use ($id, $version, $expected): CmsPage {
            $page = $this->lockPage($id, $expected);
            $this->publication->assertNotHeld($page);
            $this->preserveBaseline($page, $this->currentSnapshot($page));
            $snapshot = $this->revision($page, $version)->snapshot;
            $this->saveDraft($page, $snapshot, 'revision_restored', $this->tenantActor(), ['restored_from' => $version]);

            return $page->load(self::DEFAULT_RELATIONS);
        });
    }

    public function preview(int $id): CmsPage
    {
        /** @var CmsPage $page */
        $page = $this->findOneById($id, self::DEFAULT_RELATIONS);

        return $page->withSnapshot($this->currentSnapshot($page));
    }

    public function createPreviewLink(int $id, ?int $expected): array
    {
        return DB::transaction(function () use ($id, $expected): array {
            $page = $this->lockPage($id, $expected);
            $this->publication->assertNotHeld($page);
            $this->preserveBaseline($page, $this->currentSnapshot($page));
            $tenantId = (int) $page->tenant_id;
            $origin = $this->storefrontOrigin($tenantId);
            $expiresAt = now()->addMinutes(15);
            $version = $page->workingRevision?->revision ?? 0;
            $placements = $this->currentSnapshot($page)['blocks'];
            $blocks = $placements === [] ? [] : $this->contentBlocks->snapshotPlacements($tenantId, $placements, preview: true);
            $token = Crypt::encryptString(json_encode([
                'tenant' => $tenantId,
                'page' => $id,
                'revision' => $version,
                'expires' => $expiresAt->timestamp,
                'blocks' => $blocks,
            ], JSON_THROW_ON_ERROR));

            return [
                'url' => $origin.'/preview/cms/'.rtrim(strtr($token, '+/', '-_'), '='),
                'revision' => $version,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        });
    }

    public function resolvePreview(int $tenantId, string $token): ?CmsPage
    {
        try {
            $grant = json_decode(Crypt::decryptString(strtr($token, '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (($grant['tenant'] ?? null) !== $tenantId || ($grant['expires'] ?? 0) <= now()->timestamp) {
            return null;
        }

        $page = $this->cmsPageRepository->previewById($tenantId, (int) $grant['page'], self::PUBLIC_RELATIONS);
        if ($page === null || $page->moderation_held_at !== null) {
            return null;
        }

        $version = $page->revisions()->where('revision', (int) $grant['revision'])->first();

        if (! $version instanceof CmsPageRevision) {
            return null;
        }

        return $page->withSnapshot(array_replace($version->snapshot, ['blocks' => $grant['blocks'] ?? []]))
            ->forceFill(['revision' => $version->revision]);
    }

    public function schedule(int $id, Carbon $at, ?int $expected): CmsPage
    {
        return DB::transaction(function () use ($id, $at, $expected): CmsPage {
            $page = $this->lockPage($id, $expected);
            $this->publication->assertNotHeld($page);
            $this->assertSchedulable($page);
            $snapshot = $this->currentSnapshot($page);
            $this->assertReady($snapshot);
            $blocks = $this->mustResolvePlacements($page, $snapshot['blocks']);
            $this->preserveBaseline($page, $snapshot);
            $this->cmsPageRepository->persist($page->fill([
                'scheduled_at' => $at->utc(),
                'scheduled_revision' => $page->workingRevision->revision,
                'scheduled_blocks' => $blocks,
                'scheduled_by_id' => $this->tenantActor()?->getKey(),
                'schedule_error' => null,
            ]));
            $this->publication->changed($page, 'page.scheduled', [
                'revision' => $page->scheduled_revision,
                'scheduled_at' => $page->scheduled_at->toIso8601String(),
            ], invalidate: false);

            return $page;
        });
    }

    public function cancelSchedule(int $id, ?int $expected): CmsPage
    {
        return DB::transaction(function () use ($id, $expected): CmsPage {
            $page = $this->lockPage($id, $expected);
            $this->cmsPageRepository->persist($page->fill($this->cancelledSchedule()));
            $this->publication->changed($page, 'page.schedule_cancelled', ['revision' => $page->revision], invalidate: false);

            return $page;
        });
    }

    public function publishDue(int $tenantId): void
    {
        foreach ($this->cmsPageRepository->duePageIds($tenantId) as $id) {
            $failure = null;
            DB::transaction(function () use ($id, &$failure): void {
                $page = $this->lockPage((int) $id);
                if ($page->scheduled_at === null || $page->scheduled_at->isFuture()) {
                    return;
                }

                $actor = $page->scheduledBy;
                $roleAllowsPublishing = $actor !== null
                    && (int) $actor->tenant_id === (int) $page->tenant_id
                    && $actor->is_active
                    && ! $actor->blocked
                    && $actor->deleted_by_user_at === null
                    && $actor->hasPermission('cms-pages.publish');
                try {
                    $this->publication->assertNotHeld($page);
                    $this->assertSchedulable($page, false);
                    if (! $roleAllowsPublishing) {
                        throw ValidationException::withMessages(['schedule' => 'The scheduled publisher no longer has publishing permission.']);
                    }

                    $snapshot = $this->revision($page, $page->scheduled_revision)->snapshot;
                    $snapshot['blocks'] = $page->scheduled_blocks ?? $snapshot['blocks'];
                    // The scheduled revision is pinned even when a newer draft has since been saved.
                    $sameDraft = $page->workingRevision?->revision === $page->scheduled_revision;
                    DB::transaction(fn () => $this->publishSnapshot($page, $snapshot, $actor, $sameDraft, scheduled: true));
                } catch (ValidationException|ConflictHttpException|ModelNotFoundException $exception) {
                    $failure = $exception;
                    $page->refresh();
                    $this->cmsPageRepository->persist($page->fill(array_replace($this->cancelledSchedule(), ['schedule_error' => 'publication_failed'])));
                    $this->publication->changed($page, 'page.schedule_failed', ['revision' => $page->revision], invalidate: false);
                }
            }, attempts: 3);
            if ($failure !== null) {
                report($failure);
            }
        }
    }

    public function attachMedia(int $id, ?UploadedFile $file, array $data): CmsPage
    {
        if ($file === null) {
            return $this->attachPresignedMedia($id, $data);
        }

        $tenantId = $this->resolvedTenantId();
        $dimensions = @getimagesize($file->getPathname());
        if ($dimensions === false || $dimensions[0] * $dimensions[1] > 16_000_000) {
            throw ValidationException::withMessages(['file' => __('cms::editorial.media-invalid')]);
        }
        $disk = (string) config('cms.media_disk', 's3');
        $directory = CmsPageMedia::FILES_DIRECTORY.'/'.$tenantId.'/'.$id;
        $path = Storage::disk($disk)->putFileAs($directory, $file, $file->hashName(), ['visibility' => 'private']);
        if (! is_string($path)) {
            throw ValidationException::withMessages(['file' => __('cms::editorial.media-store')]);
        }

        try {
            return DB::transaction(function () use ($id, $data, $file, $disk, $path, $dimensions): CmsPage {
                $page = $this->lockPage($id, isset($data['revision']) ? (int) $data['revision'] : null);

                return $this->recordAttachment($page, $data, [
                    'disk' => $disk,
                    'path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'alt_text' => $data['alt_text'] ?? null,
                    'sort_order' => $data['sort_order'] ?? 0,
                    'width' => $dimensions[0],
                    'height' => $dimensions[1],
                ]);
            });
        } catch (\Throwable $exception) {
            $this->discardUncommittedUpload($disk, $path);

            throw $exception;
        }
    }

    private function attachPresignedMedia(int $id, array $data): CmsPage
    {
        $path = null;
        $disk = 's3';
        try {
            return DB::transaction(function () use ($id, $data, &$path, &$disk): CmsPage {
                $page = $this->lockPage($id, isset($data['revision']) ? (int) $data['revision'] : null);
                $actor = $this->tenantActor();
                $session = $this->cmsPageRepository->lockMediaUpload($page, $actor, $data['upload_session_id']);

                if ($session === null || $session->status !== UploadSession::STATUS_OPEN || ! $session->expires_at->isFuture()
                    || $session->file_size_bytes > PresignedUploadConstants::MAX_FILE_SIZE_BYTES) {
                    throw ValidationException::withMessages(['upload_session_id' => __('cms::editorial.upload-invalid')]);
                }

                $disk = $session->disk;
                $storage = Storage::disk($disk);
                if (! $storage->exists($session->s3_key) || $storage->size($session->s3_key) !== $session->file_size_bytes) {
                    throw ValidationException::withMessages(['upload_session_id' => __('cms::editorial.upload-missing')]);
                }

                $bytes = $storage->get($session->s3_key);
                $dimensions = is_string($bytes) && strlen($bytes) === $session->file_size_bytes ? @getimagesizefromstring($bytes) : false;
                $mime = $dimensions['mime'] ?? null;
                if ($dimensions === false || $dimensions[0] * $dimensions[1] > 16_000_000
                    || ! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                    throw ValidationException::withMessages(['upload_session_id' => __('cms::editorial.media-invalid')]);
                }

                $path = CmsPageMedia::FILES_DIRECTORY.'/'.$page->tenant_id.'/'.$id.'/'.Str::ulid();
                if (! $storage->put($path, $bytes, ['visibility' => 'private', 'ContentType' => $mime])) {
                    throw ValidationException::withMessages(['upload_session_id' => __('cms::editorial.media-store')]);
                }

                $this->cmsPageRepository->persist($session->fill(['status' => UploadSession::STATUS_COMMITTED]));
                DeleteCmsPageMediaObjectsJob::dispatch($disk, [$session->s3_key])->onQueue('maintenance')->afterCommit();

                return $this->recordAttachment($page, $data, [
                    'disk' => $disk,
                    'path' => $path,
                    'file_name' => $session->file_name,
                    'mime_type' => $mime,
                    'size' => $session->file_size_bytes,
                    'width' => $dimensions[0],
                    'height' => $dimensions[1],
                ]);
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                $this->discardUncommittedUpload($disk, $path);
            }

            throw $exception;
        }
    }

    private function discardUncommittedUpload(string $disk, string $path): void
    {
        try {
            if (! $this->cmsPageRepository->mediaExists($disk, $path)) {
                Storage::disk($disk)->delete($path);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function recordAttachment(CmsPage $page, array $data, array $asset): CmsPage
    {
        $snapshot = $this->currentSnapshot($page);
        $this->preserveBaseline($page, $snapshot);
        if (count($snapshot['media']) >= 30) {
            throw ValidationException::withMessages(['file' => __('cms::editorial.media-limit')]);
        }

        $item = $this->cmsPageRepository->createAttachment($page, $asset + ['alt_text' => $data['alt_text'] ?? null, 'sort_order' => $data['sort_order'] ?? 0]);
        $snapshot['media'][] = $this->mediaReference($item) + array_intersect_key($data, array_flip(['alt_text_en', 'alt_text_ar']));
        if (! empty($data['is_social'])) {
            $snapshot['social_image_id'] = $item->id;
        }

        $this->saveDraft($page, $snapshot, 'media_attached', $this->tenantActor(), ['media_id' => $item->id]);
        GenerateCmsPageMediaVariantsJob::dispatch((int) $page->tenant_id, (int) $page->id, (int) $item->id)->onQueue('maintenance')->afterCommit();

        return $page->load(self::DEFAULT_RELATIONS);
    }

    public function changeMedia(int $id, int $mediaId, array $data, bool $remove = false): CmsPage
    {
        return DB::transaction(function () use ($id, $mediaId, $data, $remove): CmsPage {
            $page = $this->lockPage($id, isset($data['revision']) ? (int) $data['revision'] : null);
            $snapshot = $this->currentSnapshot($page);
            $position = array_search($mediaId, array_column($snapshot['media'], 'id'), true);
            abort_if($position === false, 404);
            $this->preserveBaseline($page, $snapshot);

            if ($remove) {
                array_splice($snapshot['media'], $position, 1);
            } else {
                $snapshot['media'][$position] = array_replace(
                    $snapshot['media'][$position],
                    array_intersect_key($data, array_flip(['alt_text', 'alt_text_en', 'alt_text_ar', 'sort_order'])),
                );
            }

            if ($remove || (array_key_exists('is_social', $data) && ! $data['is_social'])) {
                if (($snapshot['social_image_id'] ?? null) === $mediaId) {
                    $snapshot['social_image_id'] = null;
                }
            } elseif (! empty($data['is_social'])) {
                $snapshot['social_image_id'] = $mediaId;
            }

            $this->saveDraft($page, $snapshot, $remove ? 'media_detached' : 'media_updated', $this->tenantActor(), ['media_id' => $mediaId]);

            return $page->load(self::DEFAULT_RELATIONS);
        });
    }

    public function findPublishedBySlug(int $tenantId, string $slug): ?CmsPage
    {
        if (! CmsPageSlug::valid($slug)) {
            return null;
        }

        return $this->referenceCache->remember(
            'cms-pages',
            $tenantId,
            $this->publication->generation($tenantId).':slug:'.CmsPageSlug::key($slug),
            fn (): ?CmsPage => $this->cmsPageRepository->getPublishedBySlug($tenantId, $slug, self::PUBLIC_RELATIONS),
        );
    }

    public function getPublishedForTenant(int $tenantId): Collection
    {
        return $this->referenceCache->remember(
            'cms-pages',
            $tenantId,
            $this->publication->generation($tenantId).':all',
            fn (): Collection => $this->cmsPageRepository->getPublishedForTenant($tenantId, ['translations']),
        );
    }

    public function resolveRedirect(int $tenantId, string $slug): ?array
    {
        if (! CmsPageSlug::valid($slug) || $this->findPublishedBySlug($tenantId, $slug) !== null) {
            return null;
        }

        $history = $this->resolveRedirectHistory($tenantId, $slug);
        if (($history['status'] ?? null) === 301) {
            if (str_ends_with($history['to'], '?lang=en')) {
                $history['to'] = substr($history['to'], 0, -strlen('?lang=en'));
            }

            return $history;
        }

        $redirect = $this->seoService->resolveRedirect($tenantId, CmsPageSlug::path($slug));
        $destination = $redirect?->to_path;
        if (! is_string($destination) || ! preg_match('~^/page/([^/?#]+)(?:\?lang=(?:en|ar))?$~D', $destination, $matches)
            || $this->findPublishedBySlug($tenantId, rawurldecode($matches[1])) === null) {
            return null;
        }

        return ['to' => $destination, 'status' => $redirect->type->value];
    }

    public function resolveRedirectHistory(int $tenantId, string $slug, ?string $locale = null): ?array
    {
        if (! CmsPageSlug::valid($slug)) {
            return null;
        }
        $alias = $this->cmsPageRepository->formerlyPublicAlias($tenantId, $slug);
        if ($alias === null) {
            return null;
        }
        $page = $this->cmsPageRepository->publishedById($tenantId, (int) $alias->cms_page_id, ['translations']);
        if ($page === null) {
            return ['to' => null, 'status' => 410];
        }
        if ($alias->is_live) {
            return null;
        }

        $locale ??= $alias->locale ?? app()->getLocale();
        $translation = $page->translatedFields()[$locale] ?? null;
        $current = $translation['slug'] ?? $page->slug;

        return ['to' => CmsPageSlug::path($current, $locale), 'status' => 301];
    }

    private function lockPage(int $id, ?int $expected = null): CmsPage
    {
        $page = $this->cmsPageRepository->lockPage($id, self::DEFAULT_RELATIONS);
        if ($expected !== null && $page->revision !== $expected) {
            throw new ConflictHttpException(__('cms::editorial.conflict'));
        }

        return $page;
    }

    private function currentSnapshot(CmsPage $page): array
    {
        return $page->workingRevision?->snapshot ?? [
            'slug' => $page->slug,
            'sort_order' => $page->sort_order,
            'translations' => $page->translatedFields(),
            'blocks' => $page->blocks ?? [],
            'media' => $page->published_media ?? $page->media->map(fn (CmsPageMedia $item): array => $this->mediaReference($item))->all(),
            'social_image_id' => $page->published_social_image_id,
        ];
    }

    private function preserveBaseline(CmsPage $page, array $snapshot): void
    {
        if ($page->workingRevision !== null) {
            return;
        }

        $baseline = $page->revisions()->firstOrCreate(['revision' => $page->revision], [
            'snapshot' => $snapshot,
            'created_by_id' => $page->created_by_id,
            'created_by_type' => $page->created_by_type,
        ]);
        if ($page->isPubliclyVisible()) {
            $this->cmsPageRepository->reserveAliases($page, $snapshot, publish: true, allowLegacyConflicts: true);
            $page->published_revision = $baseline->revision;
            $page->live_updated_at ??= $page->updated_at;
            $page->published_media ??= $snapshot['media'];
        }
        $page->draft_revision_id = $baseline->id;
        $this->cmsPageRepository->persist($page);
        $page->setRelation('workingRevision', $baseline);
    }

    private function revision(CmsPage $page, int $version): CmsPageRevision
    {
        return $page->revisions()->where('revision', $version)->firstOrFail();
    }

    private function saveDraft(CmsPage $page, array $snapshot, string $action, ?Model $actor, array $details = []): void
    {
        $this->cmsPageRepository->reserveAliases($page, $snapshot);
        $version = $this->writeRevision($page, $snapshot, $actor);
        $page->draft_revision_id = $version->id;
        if (! $page->isPubliclyVisible()) {
            $this->materialize($page, $snapshot, public: false);
        }
        $this->stampUpdatedBy($page, $actor);
        $this->cmsPageRepository->persist($page);
        $page->touch();
        $page->setRelation('workingRevision', $version);
        $this->publication->changed($page, 'page.'.$action, $details + ['revision' => $version->revision], invalidate: false);
    }

    private function publishSnapshot(CmsPage $page, array $snapshot, ?Model $actor, bool $replaceDraft = true, bool $scheduled = false): void
    {
        $this->assertReady($snapshot);
        $snapshot['blocks'] = $this->mustResolvePlacements($page, $snapshot['blocks']);
        $pendingDraft = $page->workingRevision?->snapshot;
        $this->cmsPageRepository->reserveAliases($page, $snapshot, publish: true);
        if (! $replaceDraft && $pendingDraft !== null) {
            $this->cmsPageRepository->reserveAliases($page, $pendingDraft);
        }

        $version = $this->writeRevision($page, $snapshot, $actor);
        $page->fill($this->cancelledSchedule() + [
            'status' => CmsPageStatus::PUBLISHED->value,
            'published_at' => $page->published_at ?? now(),
            'published_revision' => $version->revision,
            'live_updated_at' => now(),
        ]);
        if ($replaceDraft) {
            $page->draft_revision_id = $version->id;
            $page->setRelation('workingRevision', $version);
        }

        $this->materialize($page, $snapshot, public: true);
        $this->stampUpdatedBy($page, $actor);
        $this->cmsPageRepository->persist($page);
        $this->publication->changed($page, 'page.published', [
            'revision' => $version->revision,
            'scheduled' => $scheduled,
        ], actor: $actor);
        $this->refreshSitemap((int) $page->tenant_id);
    }

    private function materialize(CmsPage $page, array $snapshot, bool $public): void
    {
        $page->fill($snapshot['translations'] + [
            'slug' => $snapshot['slug'],
            'sort_order' => $snapshot['sort_order'],
        ]);
        if ($public) {
            $page->blocks = $snapshot['blocks'];
            $page->published_media = $snapshot['media'];
            $page->published_social_image_id = $snapshot['social_image_id'] ?? null;
        }
    }

    private function writeRevision(CmsPage $page, array $snapshot, ?Model $actor): CmsPageRevision
    {
        $next = $page->revision + 1;
        $page->revision = $next;

        return $this->cmsPageRepository->createRevision($page, [
            'revision' => $next,
            'snapshot' => $snapshot,
        ] + $this->actorAttributes('created_by', $actor));
    }

    private function assertReady(array $snapshot): void
    {
        $translations = $snapshot['translations'];
        $hasTitle = collect($translations)->contains(fn (array $translation): bool => filled($translation['title'] ?? null));
        $hasContent = collect($translations)->contains(fn (array $translation): bool => filled($this->content->html($translation['content'] ?? null)));
        if (! $hasTitle || (! $hasContent && $snapshot['blocks'] === [] && $snapshot['media'] === [])) {
            throw ValidationException::withMessages(['content' => __('cms::editorial.empty-page')]);
        }
    }

    private function validateBlocks(CmsPage $page, array $blocks): void
    {
        if ($blocks !== []) {
            $this->contentBlocks->validatePlacements((int) $page->tenant_id, $blocks);
        }
    }

    private function mustResolvePlacements(CmsPage $page, array $placements): array
    {
        return $placements === [] ? [] : $this->contentBlocks->snapshotPlacements((int) $page->tenant_id, $placements);
    }

    private function assertSchedulable(CmsPage $page, bool $requiresChanges = true): void
    {
        if ($page->status === CmsPageStatus::ARCHIVED || ($requiresChanges && $page->isPubliclyVisible() && ! $page->hasUnpublishedChanges())) {
            throw ValidationException::withMessages(['schedule' => __('cms::editorial.invalid-schedule')]);
        }
    }

    private function cancelledSchedule(): array
    {
        return ['scheduled_at' => null, 'scheduled_revision' => null, 'scheduled_blocks' => null, 'scheduled_by_id' => null, 'schedule_error' => null];
    }

    private function mediaReference(CmsPageMedia $item): array
    {
        return ['id' => (int) $item->id, 'alt_text' => $item->alt_text, 'sort_order' => $item->sort_order];
    }

    private function newLocaleSlug(string $title): string
    {
        return CmsPageSlug::fromTitle($title).'-'.Str::lower((string) Str::ulid());
    }

    private function actorAttributes(string $relation, ?Model $actor): array
    {
        return [$relation.'_id' => $actor?->getKey(), $relation.'_type' => $actor?->getMorphClass()];
    }

    private function stampUpdatedBy(CmsPage $page, ?Model $actor): void
    {
        if ($actor !== null) {
            $page->fill($this->actorAttributes('updated_by', $actor));
        }
    }

    private function tenantActor(): ?Model
    {
        $actor = Auth::guard('tenant-api')->user();

        return $actor instanceof Model ? $actor : null;
    }

    private function refreshSitemap(int $tenantId): void
    {
        DB::afterCommit(fn () => GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance'));
    }

    private function storefrontOrigin(int $tenantId): string
    {
        $origin = $this->storefrontDesign->previewContext($tenantId)['preview_url'];
        if ($origin === null) {
            throw ValidationException::withMessages(['preview' => __('cms::editorial.preview-origin')]);
        }

        return $origin;
    }
}
