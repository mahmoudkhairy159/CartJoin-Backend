<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Seo\App\Repositories\SeoMetaOverrideRepository;
use Modules\Seo\App\Repositories\SeoRedirectRepository;
use Modules\Seo\App\Services\Concerns\DerivesDefaultMeta;

/**
 * The redirect + meta lifecycle.
 *
 * Two correctness properties dominate this class (REQ-072-001) and are worth
 * stating once:
 *
 *   1. **No chain is ever more than one hop.** `createRedirect()`/`updateRedirect()`
 *      resolve the *ultimate* destination of `to_path` (walking the existing
 *      redirect graph forward) before persisting, and then re-collapse any
 *      existing redirect that points at the new `from_path` so the new
 *      redirect doesn't sit behind a two-hop chain. After any write, every
 *      redirect row's `to_path` points directly at a non-redirected path.
 *   2. **No loop can ever be created.** If the resolved ultimate destination
 *      of a redirect would equal its own `from_path`, the write is rejected
 *      with a 422 — never allowed to exist and fail at request time.
 *
 * Both rules are enforced at write time, inside a transaction.
 */
class SeoService implements SeoServiceInterface
{
    use DerivesDefaultMeta;

    /**
     * Safety valve for ultimate-destination resolution: never follow more
     * than this many hops when walking an existing (pre-collapse) graph.
     * Real chains are short; this only guards against pathological data.
     */
    protected const MAX_HOPS = 32;

    public function __construct(
        protected readonly SeoRedirectRepository $redirectRepository,
        protected readonly SeoMetaOverrideRepository $metaRepository,
    ) {}

    // ------------------------------------------------------------------
    // Redirects (REQ-072-001)
    // ------------------------------------------------------------------

    public function createRedirect(array $data, int $tenantId): SeoRedirect
    {
        $fromPath = $this->normalizePath((string) $data['from_path']);
        $toPath = $this->normalizePath((string) $data['to_path']);
        $type = $data['type'] instanceof SeoRedirectType ? $data['type'] : SeoRedirectType::MOVED_PERMANENTLY;
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        $this->assertDistinctPaths($fromPath, $toPath);
        $this->assertFromPathFree($tenantId, $fromPath);

        // Resolve the ultimate destination (collapse forward), then prove it
        // doesn't loop back to the new from_path.
        $ultimate = $this->resolveUltimateDestination($tenantId, $toPath);
        $this->assertNotLoop($fromPath, $ultimate);

        return DB::transaction(function () use ($fromPath, $ultimate, $type, $isActive, $tenantId): SeoRedirect {
            $redirect = $this->redirectRepository->create([
                'tenant_id' => $tenantId,
                'from_path' => $fromPath,
                'to_path' => $ultimate,
                'type' => $type->value,
                'is_active' => $isActive ? 1 : 0,
                'hit_count' => 0,
            ]);

            // Re-collapse backward: any existing redirect whose to_path was
            // the new from_path now points one hop too many — repoint it at
            // the same ultimate destination so the chain stays one hop.
            $this->reCollapsePointers($tenantId, $fromPath, $ultimate);

            return $redirect->fresh();
        });
    }

    public function updateRedirect(SeoRedirect $redirect, array $data): SeoRedirect
    {
        $tenantId = (int) $redirect->tenant_id;
        $fromPath = isset($data['from_path'])
            ? $this->normalizePath((string) $data['from_path'])
            : $redirect->from_path;
        $toPath = isset($data['to_path'])
            ? $this->normalizePath((string) $data['to_path'])
            : $redirect->to_path;

        $type = isset($data['type'])
            ? ($data['type'] instanceof SeoRedirectType ? $data['type'] : SeoRedirectType::from((int) $data['type']))
            : $redirect->type;
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $redirect->is_active;

        $this->assertDistinctPaths($fromPath, $toPath);

        // A different row may already own the new from_path within this tenant.
        if ($fromPath !== $redirect->from_path) {
            $this->assertFromPathFree($tenantId, $fromPath);
        }

        $ultimate = $this->resolveUltimateDestination($tenantId, $toPath, excluding: $redirect->id);
        $this->assertNotLoop($fromPath, $ultimate);

        return DB::transaction(function () use ($redirect, $fromPath, $ultimate, $type, $isActive, $tenantId): SeoRedirect {
            $updated = $this->redirectRepository->update([
                'from_path' => $fromPath,
                'to_path' => $ultimate,
                'type' => $type->value,
                'is_active' => $isActive ? 1 : 0,
            ], $redirect->id);

            $this->reCollapsePointers($tenantId, $fromPath, $ultimate);

            return $updated->fresh();
        });
    }

    public function deleteRedirect(SeoRedirect $redirect): void
    {
        DB::transaction(fn () => $this->redirectRepository->deleteOne($redirect->id));
    }

    public function listRedirects(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redirectRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findRedirect(int $tenantId, int $redirectId): ?SeoRedirect
    {
        return $this->redirectRepository->findForTenant($tenantId, $redirectId);
    }

    public function listRedirectsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redirectRepository->listGlobal($filters, $perPage);
    }

    public function findRedirectGlobal(int $redirectId): ?SeoRedirect
    {
        return $this->redirectRepository->findGlobal($redirectId);
    }

    public function resolveRedirect(int $tenantId, string $path): ?SeoRedirect
    {
        return $this->redirectRepository->findActiveByPath($tenantId, $path);
    }

    // ------------------------------------------------------------------
    // Meta (REQ-072-005)
    // ------------------------------------------------------------------

    public function updateMeta(SeoEntityType $entityType, int $entityId, int $tenantId, array $data): SeoMetaOverride
    {
        $payload = [
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'keywords' => $data['keywords'] ?? null,
            'og_image' => $data['og_image'] ?? null,
            'canonical_url' => $data['canonical_url'] ?? null,
            'noindex' => ! empty($data['noindex']) ? 1 : 0,
        ];

        $override = DB::transaction(
            fn (): SeoMetaOverride => $this->metaRepository->upsert($tenantId, $entityType, $entityId, $payload)
        );
        if ($entityType === SeoEntityType::PAGE) {
            GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();
        }

        return $override;
    }

    public function getMeta(SeoEntityType $entityType, int $entityId, int $tenantId): array
    {
        $override = $this->metaRepository->findOverride($tenantId, $entityType, $entityId);

        if ($override !== null) {
            return [
                'title' => $override->title,
                'description' => $override->description,
                'keywords' => $override->keywords,
                'canonical_url' => $override->canonical_url,
                'og_image' => $override->og_image,
                'og_image_url' => $override->og_image_url,
                'noindex' => (bool) $override->noindex,
                'override_id' => $override->id,
            ];
        }

        // No override — derive sensible defaults from the entity itself so the
        // block is always complete (never null).
        return $this->deriveDefaultMeta($entityType, $entityId, $tenantId);
    }

    public function findMetaOverride(int $tenantId, SeoEntityType $entityType, int $entityId): ?SeoMetaOverride
    {
        return $this->metaRepository->findOverride($tenantId, $entityType, $entityId);
    }

    public function listMetaEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator
    {
        return $this->metaRepository->listEntities($type, $tenantId, $search, $perPage);
    }

    public function hasMetaEntity(SeoEntityType $type, int $entityId, int $tenantId): bool
    {
        return $this->metaRepository->entityExists($type, $tenantId, $entityId);
    }

    public function listMetaGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->metaRepository->listGlobal($filters, $perPage);
    }

    // ------------------------------------------------------------------
    // Chain-collapse + loop-prevention internals
    // ------------------------------------------------------------------

    /**
     * Walk the existing redirect graph forward from `$path` until reaching a
     * path that is no one's `from_path`. Returns that ultimate destination.
     *
     * `excluding` lets `updateRedirect()` avoid matching the row being
     * rewritten (otherwise editing a redirect to itself would look like a
     * one-hop chain).
     */
    protected function resolveUltimateDestination(int $tenantId, string $path, ?int $excluding = null): string
    {
        $seen = [$path => true];
        $current = $path;
        $hops = 0;

        while ($hops < self::MAX_HOPS) {
            $query = SeoRedirect::where('tenant_id', $tenantId)->where('from_path', $current);
            if ($excluding !== null) {
                $query->where('id', '!=', $excluding);
            }
            $next = $query->first();

            if ($next === null) {
                return $current;
            }

            $current = $next->to_path;

            // Guard against a pre-existing circular graph (shouldn't be possible
            // given the write-time guards, but be defensive against hand-edited
            // data).
            if (isset($seen[$current])) {
                return $current;
            }
            $seen[$current] = true;
            $hops++;
        }

        return $current;
    }

    /**
     * Repoint every redirect whose `to_path` is `$fromPath` at `$ultimate`,
     * so introducing a redirect never leaves a two-hop chain behind it.
     */
    protected function reCollapsePointers(int $tenantId, string $fromPath, string $ultimate): void
    {
        if ($fromPath === $ultimate) {
            return;
        }

        $pointers = $this->redirectRepository->findPointingAt($tenantId, $fromPath);

        foreach ($pointers as $pointer) {
            // Repointing must not create a loop (a pointer whose from_path is
            // the ultimate destination would loop — should not happen given the
            // earlier guard, but be defensive).
            if ($pointer->from_path === $ultimate) {
                continue;
            }
            $this->redirectRepository->update(['to_path' => $ultimate], $pointer->id);
        }
    }

    protected function assertDistinctPaths(string $from, string $to): void
    {
        if ($from == $to) { // phpcs:ignore -- loose comparison intentional for path strings
            throw new SeoValidationException(
                __('seo::app.errors.loop-detected'),
                'loop_detected',
            );
        }
    }

    protected function assertFromPathFree(int $tenantId, string $fromPath): void
    {
        $existing = $this->redirectRepository->findByFromPath($tenantId, $fromPath);

        if ($existing !== null) {
            throw new SeoValidationException(
                __('seo::app.errors.duplicate-from-path'),
                'duplicate_from_path',
            );
        }
    }

    protected function assertNotLoop(string $fromPath, string $ultimateDestination): void
    {
        if ($fromPath == $ultimateDestination) { // phpcs:ignore -- loose comparison intentional
            throw new SeoValidationException(
                __('seo::app.errors.loop-detected'),
                'loop_detected',
            );
        }
    }

    /**
     * Normalize a path: leading/trailing whitespace trimmed. Paths are stored
     * verbatim otherwise (the doc treats them as opaque tenant URL paths).
     */
    protected function normalizePath(string $path): string
    {
        return trim($path);
    }
}
