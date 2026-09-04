<?php

declare(strict_types=1);

namespace Modules\Cart\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

/**
 * Active carts with 1–2 line items for the first few users per tenant (EGP).
 */
class CartSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $egpId = Currency::query()->where('code', 'EGP')->value('id');
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty() || $egpId === null) {
            $this->command?->warn('CartSeeder: tenants or EGP currency missing.');

            return;
        }

        $carts = 0;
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
                ->limit(5)
                ->get(['id', 'price']);

            if ($users->isEmpty() || $variants->isEmpty()) {
                continue;
            }

            foreach ($users as $userIndex => $user) {
                $cart = Cart::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'user_id' => $user->id,
                    ],
                    [
                        'currency_id' => $egpId,
                        'coupon_id' => null,
                        'coupon_code' => null,
                        'coupon_discount' => '0.00',
                        'subtotal' => '0.00',
                        'discount_total' => '0.00',
                        'tax_total' => '0.00',
                        'shipping_total' => '0.00',
                        'grand_total' => '0.00',
                        'expires_at' => $this->seedNow()->addDays(14),
                    ]
                );

                if ($cart->wasRecentlyCreated) {
                    $carts++;
                }

                $picked = $variants->slice($userIndex % max(1, $variants->count() - 1), 2);
                $subtotal = '0.00';

                foreach ($picked as $variant) {
                    $qty = 1;
                    $unit = (string) ($variant->price ?? '199.00');
                    $line = bcmul($unit, (string) $qty, 2);

                    $item = CartItem::withoutGlobalScopes()->firstOrCreate(
                        [
                            'cart_id' => $cart->id,
                            'variant_id' => $variant->id,
                        ],
                        [
                            'tenant_id' => $tenant->id,
                            'quantity' => $qty,
                            'unit_price' => $unit,
                            'unit_discount' => '0.00',
                            'tax_amount' => '0.00',
                            'line_total' => $line,
                        ]
                    );

                    if ($item->wasRecentlyCreated) {
                        $items++;
                    }

                    $subtotal = bcadd($subtotal, $line, 2);
                }

                $cart->forceFill([
                    'subtotal' => $subtotal,
                    'grand_total' => $subtotal,
                    'currency_id' => $egpId,
                    'expires_at' => $this->seedNow()->addDays(14),
                ])->save();
            }
        }

        $this->seedStatistics('CartSeeder', [
            'Tenants (capped at 5)' => $tenants->count(),
            'Carts created' => $carts,
            'Items created' => $items,
        ]);
    }
}
