<?php

declare(strict_types=1);

namespace Modules\Banner\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Banner\App\Contracts\BannerDestinationRepositoryInterface;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Models\Banner;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\Product\App\Models\Product;
use Prettus\Repository\Eloquent\BaseRepository;

class BannerDestinationRepository extends BaseRepository implements BannerDestinationRepositoryInterface
{
    public function model(): string
    {
        return Banner::class;
    }

    public function options(int $tenantId, BannerDestinationType $type, ?string $search, ?int $id): Collection
    {
        $query = $this->publishedDestinations($tenantId, $type);
        if ($id !== null) {
            $query->whereKey($id);
        } elseif ($search !== null && $search !== '') {
            $label = $type === BannerDestinationType::PAGE ? 'title' : 'name';
            $like = '%'.$search.'%';
            $query->whereHas('translations', fn (Builder $translation): Builder => $translation
                ->where(fn (Builder $field): Builder => $field->where($label, 'like', $like)->orWhere('slug', 'like', $like)));
        }

        return $query->orderByDesc($query->getModel()->getQualifiedKeyName())->limit(25)->get();
    }

    public function findPublished(int $tenantId, BannerDestinationType $type, int $id): ?Model
    {
        return $this->publishedDestinations($tenantId, $type)->find($id);
    }

    private function publishedDestinations(int $tenantId, BannerDestinationType $type): Builder
    {
        $query = match ($type) {
            BannerDestinationType::PRODUCT => Product::query()->published(),
            BannerDestinationType::CATEGORY => Category::query()->active(),
            BannerDestinationType::PAGE => CmsPage::query()->published(),
            BannerDestinationType::FLASH_SALE => FlashSale::query()->liveAt(now('UTC')),
        };

        return $query->where($query->qualifyColumn('tenant_id'), $tenantId)->with('translations');
    }
}
