<?php

declare(strict_types=1);

namespace Modules\Banner\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Banner\App\Contracts\BannerDestinationRepositoryInterface;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;

final readonly class BannerDestinationService implements BannerDestinationServiceInterface
{
    public function __construct(
        private BannerDestinationRepositoryInterface $repository,
        private FlashSaleAllocationInterface $flashSales,
    ) {}

    public function options(int $tenantId, BannerDestinationType $type, ?string $search = null, ?int $id = null): array
    {
        if (! $this->enabled($tenantId, $type)) {
            return [];
        }

        return $this->repository->options($tenantId, $type, $search, $id)
            ->map(fn (Model $destination): ?array => $this->option($type, $destination))
            ->filter()->values()->all();
    }

    public function prepareWrite(array $data, int $tenantId): array
    {
        if (! array_key_exists('destination_type', $data)) {
            return $data;
        }

        if ($data['destination_type'] === null) {
            $data['destination_id'] = null;
            $data['link_url'] = $data['link_url'] ?? null;

            return $data;
        }

        $type = BannerDestinationType::fromKey($data['destination_type'])
            ?? throw ValidationException::withMessages(['destination_type' => __('validation.in', ['attribute' => 'destination type'])]);
        $id = (int) ($data['destination_id'] ?? 0);
        $url = $this->publicUrl($tenantId, $type, $id, null)
            ?? throw ValidationException::withMessages(['destination_id' => __('banner::app.banners.unavailable-destination')]);

        $data['destination_type'] = $type;
        $data['destination_id'] = $id;
        $data['link_url'] = strlen($url) <= 255 ? $url : null;

        return $data;
    }

    public function publicUrl(int $tenantId, ?BannerDestinationType $type, ?int $id, ?string $manualUrl): ?string
    {
        if ($type === null) {
            return $manualUrl;
        }

        if ($id === null || ! $this->enabled($tenantId, $type)) {
            return null;
        }

        $destination = $this->repository->findPublished($tenantId, $type, $id);

        return $destination === null ? null : ($this->option($type, $destination)['url'] ?? null);
    }

    private function enabled(int $tenantId, BannerDestinationType $type): bool
    {
        return $type !== BannerDestinationType::FLASH_SALE || $this->flashSales->enabledForTenant($tenantId);
    }

    /**
     * @return array{id: int, label: string, url: string}|null
     */
    private function option(BannerDestinationType $type, Model $destination): ?array
    {
        $id = (int) $destination->getKey();
        $slug = (string) $destination->getAttribute('slug');
        $url = match ($type) {
            BannerDestinationType::PRODUCT => $slug === '' ? null : '/product/'.rawurlencode($slug),
            BannerDestinationType::CATEGORY => '/shop?categoryId='.$id,
            BannerDestinationType::PAGE => $slug === '' ? null : '/page/'.rawurlencode($slug),
            BannerDestinationType::FLASH_SALE => '/flash/'.rawurlencode($slug !== '' ? $slug : (string) $id),
        };
        if ($url === null) {
            return null;
        }

        $label = $destination->getAttribute($type === BannerDestinationType::PAGE ? 'title' : 'name');

        return ['id' => $id, 'label' => $label ?: $slug ?: (string) $id, 'url' => $url];
    }
}
