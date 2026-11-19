<?php

declare(strict_types=1);

namespace Modules\Banner\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Banner\App\Repositories\BannerRepository;
use Modules\Banner\App\resources\User\Banner\BannerResource;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;

class BannerService extends BaseService implements BannerServiceInterface
{
    public function __construct(
        protected BannerRepository $bannerRepository,
        protected BannerDestinationServiceInterface $destinations,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->bannerRepository;
    }

    /**
     * Create a banner. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     *
     * Admin carve-out (Principle I exception): Platform Admin is the one
     * legitimate cross-tenant writer. Admin create supplies a validated
     * `tenant_id` from the request body, which is passed straight through
     * to the repository. This is a documented, sanctioned exception — not
     * a tenant-isolation leak.
     */
    public function createOne(array $data): Model
    {
        $data = $this->normalizeWriteData($data);

        if ($this->currentGuardIsAdmin()) {
            return parent::createOne($this->destinations->prepareWrite($data, (int) $data['tenant_id']));
        }

        // Tenant/User surface: strip any client-supplied tenant_id
        // and stamp it from the authenticated user.
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;
        $data['draft'] = (bool) ($data['draft'] ?? false) || ! $this->canPublish();

        return parent::createOne($this->destinations->prepareWrite($data, $tenantId));
    }

    /**
     * Resolve the banner before staging new media so a missing record returns 404.
     */
    public function updateOne(array $data, int $id): bool
    {
        $banner = $this->findOneById($id);
        $data['draft'] = (bool) ($data['draft'] ?? false) || ! $this->canPublish();
        $data = $this->normalizeWriteData($data);

        if ($banner->destination_type !== null
            && ($data['destination_type'] ?? null) === $banner->destination_type->key()
            && (int) ($data['destination_id'] ?? 0) === $banner->destination_id) {
            // An unavailable existing destination should not block other edits.
            // Publication still rechecks that a visible banner can link to it.
            $data['destination_type'] = $banner->destination_type;
            $data['destination_id'] = $banner->destination_id;
            $data['link_url'] = $banner->link_url;
        } else {
            $data = $this->destinations->prepareWrite($data, (int) $banner->tenant_id);
        }

        return parent::updateOne($data, $id);
    }

    public function deleteOne(int $id): bool
    {
        if (! $this->bannerRepository->deleteOne($id, $this->canPublish())) {
            throw new Exception(__('banner::app.banners.deleted-failed'));
        }

        return true;
    }

    public function toggleIsActive(int $id): bool
    {
        return $this->bannerRepository->toggleIsActive($id, $this->canPublish());
    }

    /**
     * Read scheduled visibility at request time, including on warm storefront pages.
     * Throws when the placement key is unknown so callers map it to a 404.
     */
    public function getActiveBanners(string $placement, int $tenantId, ?CarbonInterface $at = null): Collection
    {
        $case = BannerPlacement::fromKey($placement)
            ?? throw new Exception(__('banner::app.banners.invalid-placement'));

        return $this->bannerRepository->getActiveForPlacement($tenantId, $case->value, at: $at);
    }

    public function nextStartAt(array $placements, int $tenantId, CarbonInterface $at): ?string
    {
        return $this->bannerRepository->nextStartAt($tenantId, $placements, $at)?->toISOString();
    }

    public function hasPendingPublication(int $tenantId): bool
    {
        return $this->bannerRepository->hasPendingPublication($tenantId);
    }

    public function findActiveBanner(int $bannerId, BannerPlacement $placement, int $tenantId): ?Banner
    {
        return $this->bannerRepository->getActiveForPlacement($tenantId, $placement->value, $bannerId)->first();
    }

    public function previewBanners(int $tenantId): array
    {
        return BannerResource::collection($this->bannerRepository->previewBanners($tenantId))->resolve();
    }

    public function publishPending(int $tenantId): void
    {
        $this->bannerRepository->publishPending($tenantId, function (Banner $banner) use ($tenantId): void {
            if ($banner->destination_type !== null && ! in_array($banner->windowState(now('UTC')), ['paused', 'ended'], true)
                && $this->destinations->publicUrl($tenantId, $banner->destination_type, $banner->destination_id, null) === null) {
                throw ValidationException::withMessages(['banners.'.$banner->id.'.destination_id' => __('banner::app.banners.unavailable-destination')]);
            }
        });
    }

    private function normalizeWriteData(array $data): array
    {
        foreach (['sort_order' => 1, 'link_target' => '_self'] as $field => $default) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = $default;
            }
        }

        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = Date::parse($data[$field])->utc();
            }
        }

        return $data;
    }

    private function canPublish(): bool
    {
        return $this->currentGuardIsAdmin()
            || Auth::guard('tenant-api')->user()?->hasPermission('storefront.settings.manage') === true;
    }

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
