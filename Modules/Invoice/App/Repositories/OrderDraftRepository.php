<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\OrderDraft;
use Modules\Invoice\App\Models\OrderDraftReminder;
use Modules\Product\App\Models\ProductVariant;
use Modules\User\App\Models\User;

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
        $now = now();
        $counts = DB::table('order_drafts as draft')
            ->leftJoin('invoices as invoice', fn ($join) => $join->on('invoice.id', '=', 'draft.invoice_id')
                ->on('invoice.tenant_id', '=', 'draft.tenant_id'))
            ->leftJoin('order_draft_reminders as reminder', fn ($join) => $join->on('reminder.order_draft_id', '=', 'draft.id')
                ->on('reminder.tenant_id', '=', 'draft.tenant_id'))
            ->where('draft.tenant_id', $tenantId)->whereBetween('draft.created_at', [$now->copy()->subDays(30), $now])
            ->selectRaw('COUNT(*) as created, COUNT(draft.placed_at) as placed, COUNT(invoice.paid_at) as paid, '
                .'COUNT(reminder.id) as reminders_requested, COUNT(reminder.sent_at) as reminders_sent, '
                .'COUNT(reminder.suppressed_at) as reminders_suppressed')->first();

        return array_map('intval', (array) $counts);
    }

    public function buyer(int $tenantId, int $buyerId): User
    {
        return $this->eligibleBuyer($tenantId, $buyerId)->firstOrFail();
    }

    public function buyerForReminder(int $tenantId, int $buyerId): ?User
    {
        return $this->eligibleBuyer($tenantId, $buyerId)->lockForUpdate()->first();
    }

    private function eligibleBuyer(int $tenantId, int $buyerId): Builder
    {
        return User::query()->whereKey($buyerId)->where('users.is_guest', 0)->where('users.is_active', 1)
            ->where('users.blocked', 0)->whereNull('users.deleted_by_user_at')
            ->join('tenant_customers', 'tenant_customers.user_id', '=', 'users.id')
            ->where('tenant_customers.tenant_id', $tenantId)->where('tenant_customers.is_active', 1)
            ->where('tenant_customers.blocked', 0)->select('users.*');
    }

    public function scheduleReminder(OrderDraft $draft): OrderDraftReminder
    {
        return $draft->reminder()->create([
            'tenant_id' => $draft->tenant_id,
            'scheduled_for' => $draft->expires_at->subHours(6),
        ]);
    }

    public function pendingReminders(int $tenantId): Builder
    {
        return OrderDraftReminder::query()->where('tenant_id', $tenantId)->whereNull('sent_at')->whereNull('suppressed_at');
    }

    public function suppressReminder(OrderDraft $draft, CarbonInterface $time): void
    {
        $this->pendingReminders((int) $draft->tenant_id)->where('order_draft_id', $draft->id)
            ->update(['suppressed_at' => $time]);
    }

    public function eachDueReminder(callable $dispatch): void
    {
        DB::table('order_draft_reminders')->whereNull('sent_at')->whereNull('suppressed_at')
            ->where('scheduled_for', '<=', now())->select(['id', 'tenant_id'])->chunkById(100, function ($reminders) use ($dispatch): void {
                foreach ($reminders as $reminder) {
                    $dispatch((int) $reminder->tenant_id, (int) $reminder->id);
                }
            });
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
