<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\OrderDraftServiceInterface;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\Models\OrderDraft;
use Modules\Invoice\App\Repositories\OrderDraftRepository;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;

final readonly class OrderDraftService implements OrderDraftServiceInterface
{
    public function __construct(
        private OrderDraftRepository $drafts,
        private CheckoutServiceInterface $checkout,
        private CurrencyServiceInterface $currencies,
        private EntitlementServiceInterface $entitlements,
    ) {}

    public function list(int $tenantId): array
    {
        $origin = $this->origin($tenantId);
        $drafts = $this->drafts->scoped($tenantId)->with('currency')->latest('id')->paginate(15);
        $conversion = $this->drafts->recentConversion($tenantId);

        return [
            'available' => $origin !== null && $this->entitlements->canStartSales($tenantId),
            'items' => $drafts->getCollection()->map(fn (OrderDraft $draft): array => $this->tenantPayload($draft, $origin))->values(),
            'pagination' => ['current_page' => $drafts->currentPage(), 'last_page' => $drafts->lastPage(), 'total' => $drafts->total()],
            'last_30_days' => $conversion,
        ];
    }

    public function create(int $tenantId, int $actorId, array $input): array
    {
        $origin = $this->origin($tenantId);
        abort_unless($origin !== null && $this->entitlements->canStartSales($tenantId), 409, __('invoice::drafts.unavailable'));
        $lines = collect($input['items'])->map(fn (array $line): array => [
            'variant_id' => (int) $line['variant_id'], 'quantity' => (int) $line['quantity'],
        ])->sortBy('variant_id')->values()->all();
        $buyerId = (int) $input['user_id'];
        $draft = DB::transaction(function () use ($tenantId, $actorId, $input, $lines, $buyerId): OrderDraft {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $existing = $this->drafts->scoped($tenantId)->where('tenant_admin_id', $actorId)
                ->where('request_key', $input['request_key'])->first();
            if ($existing) {
                $existingLines = array_map(fn (array $line): array => [
                    'variant_id' => (int) $line['variant_id'], 'quantity' => (int) $line['quantity'],
                ], $existing->lines);
                abort_unless((int) $existing->user_id === $buyerId && $existingLines === $lines, 409, __('invoice::drafts.request-changed'));

                return $existing;
            }
            $currency = $this->currencies->findDefault((string) config('cart.default_currency', 'USD'));
            abort_unless($currency, 409, __('invoice::drafts.unavailable'));
            $draft = new OrderDraft([
                'tenant_id' => $tenantId, 'user_id' => $buyerId, 'tenant_admin_id' => $actorId,
                'currency_id' => $currency->id, 'public_id' => (string) Str::uuid(), 'request_key' => $input['request_key'],
                'lines' => $lines, 'expires_at' => now()->addDay(),
            ]);
            $cart = $this->drafts->asCart($draft);
            $draft->lines = $cart->items->map(fn ($item): array => [
                'variant_id' => (int) $item->variant_id, 'quantity' => (int) $item->quantity,
                'product_name' => $item->variant->product->name,
                'variant_name' => $item->variant->sku,
            ])->all();
            $draft->save();

            return $draft;
        }, 3);

        return $this->tenantPayload($draft, $origin);
    }

    public function revoke(int $tenantId, string $id): array
    {
        $draft = DB::transaction(function () use ($tenantId, $id): OrderDraft {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $draft = $this->drafts->scoped($tenantId)->where('public_id', $id)->lockForUpdate()->firstOrFail();
            abort_if($draft->placed_at !== null, 409, __('invoice::drafts.closed'));
            if ($draft->isOpen()) {
                $draft->update(['revoked_at' => now()]);
            }

            return $draft;
        }, 3);

        return $this->tenantPayload($draft, $this->origin($tenantId));
    }

    public function showForBuyer(int $tenantId, int $buyerId, string $id): array
    {
        return $this->payload($this->drafts->forBuyer($tenantId, $buyerId, $id));
    }

    public function quoteForBuyer(int $tenantId, int $buyerId, string $id, array $input): array
    {
        $draft = $this->drafts->forBuyer($tenantId, $buyerId, $id);
        abort_unless($draft->isOpen(), 409, __('invoice::drafts.closed'));

        return $this->checkout->quoteDraft($draft, $input);
    }

    public function confirm(int $tenantId, int $buyerId, string $id, array $input): CheckoutResult
    {
        return $this->checkout->checkoutDraft($this->drafts->forBuyer($tenantId, $buyerId, $id), $input);
    }

    private function origin(int $tenantId): ?string
    {
        $origin = config('invoice.order_draft_storefronts', [])[$tenantId] ?? null;

        return is_string($origin) && DiscoveryOrigin::allows($origin) ? rtrim($origin, '/') : null;
    }

    private function tenantPayload(OrderDraft $draft, ?string $origin): array
    {
        return [
            ...$this->payload($draft),
            'user_id' => (int) $draft->user_id,
            'share_url' => $origin && $draft->isOpen() ? $origin.'/order-drafts/'.$draft->public_id : null,
        ];
    }

    private function payload(OrderDraft $draft): array
    {
        return [
            'id' => $draft->public_id,
            'status' => match (true) {
                $draft->placed_at !== null => 'placed',
                $draft->revoked_at !== null => 'revoked',
                $draft->expires_at->isPast() => 'expired',
                default => 'open',
            },
            'expires_at' => $draft->expires_at->toIso8601String(),
            'invoice_id' => $draft->invoice_id,
            'currency' => $draft->currency?->code,
            'items' => $draft->lines,
        ];
    }
}
