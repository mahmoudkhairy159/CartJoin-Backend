<?php

declare(strict_types=1);

namespace Modules\Wishlist\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

/**
 * Wishlists with a few saved variants for demo Egyptian shoppers.
 */
class WishlistSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('WishlistSeeder: no tenants.');

            return;
        }

        $wishlists = 0;
        $items = 0;

        foreach ($tenants as $tenant) {
            $users = User::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->limit(3)
                ->get(['id']);

            $variants = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->orderBy('id')
                ->limit(6)
                ->pluck('id');

            if ($users->isEmpty() || $variants->isEmpty()) {
                continue;
            }

            foreach ($users as $user) {
                $wishlist = Wishlist::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'user_id' => $user->id,
                    ]
                );

                if ($wishlist->wasRecentlyCreated) {
                    $wishlists++;
                }

                foreach ($variants->take(2) as $variantId) {
                    $item = WishlistItem::withoutGlobalScopes()->firstOrCreate(
                        [
                            'wishlist_id' => $wishlist->id,
                            'variant_id' => $variantId,
                        ],
                        [
                            'tenant_id' => $tenant->id,
                            'added_at' => $this->seedNow()->subDays(rand(1, 20)),
                        ]
                    );

                    if ($item->wasRecentlyCreated) {
                        $items++;
                    }
                }
            }
        }

        $this->seedStatistics('WishlistSeeder', [
            'Wishlists created' => $wishlists,
            'Items created' => $items,
        ]);
    }
}
