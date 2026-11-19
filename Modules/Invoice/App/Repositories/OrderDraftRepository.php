<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Invoice\App\Models\OrderDraft;
use Modules\Product\App\Models\ProductVariant;
use Modules\User\App\Models\User;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;

final class OrderDraftRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return OrderDraft::class;
    }

    public function scoped(int $tenantId): Builder
    {
        return OrderDraft::query()->where('tenant_id', $tenantId);
    }

    public function forBuyer(int $tenantId, int $buyerId, string $id, bool $lock = false): OrderDraft
    {
        return $this->scoped($tenantId)->where('user_id', $buyerId)->where('public_id', $id)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
    }

    public function recentConversion(int $tenantId): array
    {
        $counts = DB::table('order_drafts as draft')
            ->leftJoin('invoices as invoice', fn ($join) => $join->on('invoice.id', '=', 'draft.invoice_id')
                ->on('invoice.tenant_id', '=', 'draft.tenant_id'))
            ->where('draft.tenant_id', $tenantId)->where('draft.created_at', '>=', now()->subDays(30))
            ->selectRaw('COUNT(*) as created, COUNT(draft.placed_at) as placed, COUNT(invoice.paid_at) as paid')->first();

        return ['created' => (int) $counts->created, 'placed' => (int) $counts->placed, 'paid' => (int) $counts->paid];
    }

    public function buyer(int $tenantId, int $buyerId): User
    {
        return User::query()->whereKey($buyerId)->where('is_guest', 0)->where('is_active', 1)
            ->where('blocked', 0)->whereNull('deleted_by_user_at')
            ->whereHas('tenantCustomers', fn (Builder $query) => $query->where('tenant_customers.tenant_id', $tenantId)
                ->where('tenant_customers.is_active', 1)->where('tenant_customers.blocked', 0))
            ->firstOrFail();
    }

    public function asCart(OrderDraft $draft): Cart
    {
        $cart = new Cart([
            'tenant_id' => $draft->tenant_id, 'user_id' => $draft->user_id, 'currency_id' => $draft->currency_id,
        ]);
        $cart->setRelation('user', $this->buyer((int) $draft->tenant_id, (int) $draft->user_id));
        $cart->setRelation('currency', $draft->currency);
        $variants = ProductVariant::query()->where('tenant_id', $draft->tenant_id)
            ->whereIn('id', array_column($draft->lines, 'variant_id'))->with(['product', 'image'])->get()->keyBy('id');
        $items = new Collection;
        foreach ($draft->lines as $line) {
            $item = new CartItem([
                'tenant_id' => $draft->tenant_id, 'variant_id' => $line['variant_id'], 'quantity' => $line['quantity'],
            ]);
            $item->setAttribute('id', $line['variant_id']);
            $item->setRelation('variant', $variants->get($line['variant_id']));
            if (! $item->isAvailable()) {
                throw new CheckoutValidationException(['items' => __('cart::app.cart-item.not-found')]);
            }
            $items->push($item);
        }
        $cart->setRelation('items', $items);

        return $cart;
    }
}
