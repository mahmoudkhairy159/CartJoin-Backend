<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\GuestShoppingRepositoryInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Models\Shipment;
use Modules\User\App\Models\User;

class GuestShoppingRepository extends CustomBaseRepository implements GuestShoppingRepositoryInterface
{
    public function model(): string
    {
        return GuestShoppingSession::class;
    }

    public function startSession(int $tenantId, int $userId, string $tokenHash, DateTimeInterface $expiresAt): GuestShoppingSession
    {
        return $this->requireStored($this->create([
            'tenant_id' => $tenantId, 'user_id' => $userId,
            'token_hash' => $tokenHash, 'expires_at' => $expiresAt,
        ]));
    }

    public function lockGuest(GuestShoppingSession $session): User
    {
        return $session->user()->where('tenant_id', $session->tenant_id)->where('is_guest', 1)->where('is_active', 1)
            ->where('blocked', 0)->whereNull('deleted_by_user_at')->lockForUpdate()->firstOrFail();
    }

    public function recordContact(User $guest, string $name, string $phone, ?string $email): void
    {
        $this->updateGuest($guest, ['name' => $name, 'guest_phone' => $phone, 'guest_email' => $email]);
    }

    public function promoteGuest(User $guest, array $account): void
    {
        $this->updateGuest($guest, $account + ['guest_phone' => null, 'guest_email' => null]);
    }

    private function updateGuest(User $guest, array $changes): void
    {
        if (! $guest->update($changes)) {
            throw new \RuntimeException('Guest account changes were not persisted.');
        }
    }

    public function guestOrder(int $tenantId, string $number): ?Order
    {
        return Order::query()
            ->where('tenant_id', $tenantId)->where('order_number', $number)->where('is_guest_checkout', 1)
            ->whereHas('user', fn ($q) => $q->where('tenant_id', $tenantId)->where('is_guest', 1)->where('is_active', 1)->where('blocked', 0))
            ->with(['user', 'invoice' => fn ($q) => $q->where('tenant_id', $tenantId), 'addresses' => fn ($q) => $q->where('tenant_id', $tenantId)->where('type', OrderAddressTypeCode::SHIPPING->value)])->first();
    }

    public function shipmentStatuses(int $tenantId, int $orderId): array
    {
        return Shipment::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereNull('voided_at')->orderBy('id')->get(['status', 'verified_status', 'verified_status_at', 'updated_at'])->map(fn ($shipment) => [
                'status' => $shipment->verified_status?->label() ?? ($shipment->status->isPhysical()
                    ? __('shipping::app.fulfillment.unverified_label') : $shipment->status->label()),
                'updated_at' => ($shipment->verified_status_at ?? $shipment->updated_at)?->toAtomString(),
            ])->all();
    }

    public function resolve(string $token, int $tenantId): ?GuestShoppingSession
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())
            ->whereHas('user', fn ($query) => $query->where('is_guest', 1)->where('is_active', 1)->where('blocked', 0)->where('tenant_id', $tenantId))
            ->with('user')->first();
    }

    public function lockSession(int $id, int $tenantId): GuestShoppingSession
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function registeredBuyer(string $phone): ?User
    {
        return User::withoutGlobalScopes()
            ->where('normalized_phone', $phone)->where('is_guest', 0)->lockForUpdate()->first();
    }

    public function buyerCanAccessStore(int $tenantId, int $buyerId): bool
    {
        $relationship = DB::table('tenant_customers')->where('tenant_id', $tenantId)
            ->where('user_id', $buyerId)->lockForUpdate()->first(['is_active', 'blocked']);

        return $relationship === null || ((int) $relationship->is_active === 1 && (int) $relationship->blocked === 0);
    }

    public function purchase(int $tenantId, int $guestId, ?int $invoiceId, bool $lock = false): ?Invoice
    {
        $matches = Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $guestId)
            ->when($invoiceId !== null, fn ($query) => $query->whereKey($invoiceId))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->whereNotExists(fn ($orders) => $orders->selectRaw('1')->from('orders')->whereColumn('orders.invoice_id', 'invoices.id')
                ->where(fn ($owner) => $owner->where('orders.tenant_id', '!=', $tenantId)
                    ->orWhereNull('orders.user_id')->orWhere('orders.user_id', '!=', $guestId)))
            ->with(['orders' => fn ($orders) => $orders->where('tenant_id', $tenantId)->orderBy('id'),
                'orders.addresses' => fn ($addresses) => $addresses->where('tenant_id', $tenantId)
                    ->where('type', OrderAddressTypeCode::SHIPPING->value)])
            ->orderBy('id')->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function transferPurchase(Invoice $invoice, int $tenantId, int $guestId, int $buyerId): void
    {
        $orderIds = $invoice->orders->modelKeys();
        $updatedOrders = DB::table('orders')->where('tenant_id', $tenantId)->where('user_id', $guestId)
            ->where('invoice_id', $invoice->id)->whereIn('id', $orderIds)
            ->update(['user_id' => $buyerId]);
        abort_unless($updatedOrders === count($orderIds), 409);

        // The claim transfers account access while the finalised billing snapshots stay intact.
        $updatedInvoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('user_id', $guestId)
            ->where('id', $invoice->id)->update(['user_id' => $buyerId]);
        abort_unless($updatedInvoice === 1, 409);
        if ($invoice->checkout_session_id !== null) {
            $updated = DB::table('checkout_sessions')->where('tenant_id', $tenantId)->where('user_id', $guestId)
                ->where('public_id', $invoice->checkout_session_id)->whereNotNull('confirmed_at')
                ->update(['user_id' => $buyerId]);
            abort_unless($updated === 1, 409);
        }
    }

    public function hasOtherPurchases(int $tenantId, int $guestId, int $invoiceId): bool
    {
        return Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $guestId)
            ->where('id', '!=', $invoiceId)->exists()
            || Order::query()->where('tenant_id', $tenantId)->where('user_id', $guestId)
                ->where(fn ($query) => $query->whereNull('invoice_id')->orWhere('invoice_id', '!=', $invoiceId))
                ->exists();
    }

    public function cart(int $tenantId, int $buyerId): ?Cart
    {
        return Cart::query()->where('tenant_id', $tenantId)->where('user_id', $buyerId)->lockForUpdate()->first();
    }

    public function revoke(int $tenantId, int $guestId): void
    {
        $this->model->newQuery()->where('tenant_id', $tenantId)->where('user_id', $guestId)->delete();
    }
}
